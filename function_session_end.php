<?php
/**
 * function_session_end.php
 *
 * 会の終わり (区切り) の時刻と、それまでに予約が収まるかの見込み。
 * 予約一覧 (build_requestlist_data) に載せる情報、exec.php の受付判定、
 * 区切りの時刻での小休止の自動挿入 (予約一覧の取得と自動再生のループから呼ぶ) で使う。
 *
 * 区切りは SESSION_END_SLOTS 個まで登録できる (休憩・終了など)。
 * 設定 (config.ini。管理画面 init.php の「会の終わり (区切り)」で変更する。N = 1〜SESSION_END_SLOTS):
 *   session_endN_at    区切りの日時 "YYYY-MM-DDTHH:MM" (URL エンコード済み)。空ならその行は使わない
 *   session_endN_name  区切りの名前 (「休憩」「終了」など。空でもよい)
 *   session_endN_limit 1 = この区切りを超える予約を断る / それ以外 = 残り時間の表示だけ
 *   session_endN_pause 1 = この時刻になったら、再生中の曲の次に小休止を入れる
 *
 * 表示と判定は「次の区切り」(これから来るいちばん近い区切り) に対して行う。
 * 区切りを過ぎると次の区切りに切り替わる。最後の区切りだけは、過ぎてから
 * SESSION_END_EXPIRE_SECONDS の間「過ぎました」と出し、その後は無効になる
 * (前の会の設定が残ったまま、次の日の予約を止めてしまわないように)。
 *
 * 見込みの考え方:
 *   予約が全部終わるまでの秒数 = 再生中の曲の残り + 未再生の曲の長さの合計
 *   長さが分からない曲 (URL指定・小休止・解析できないファイル) は 0 秒として数える。
 *   再生中の曲の残りは MPC-BE の再生位置から求め、取れなければその曲の長さ全体とする。
 */

/** 登録できる区切りの数 */
const SESSION_END_SLOTS = 5;

/** 最後の区切りを過ぎてからこの秒数たつと、区切りの設定を無効として扱う */
const SESSION_END_EXPIRE_SECONDS = 10800; // 3 時間

/** 小休止の自動挿入は、区切りの時刻からこの秒数の間だけ行う (遅れて気づいたときに今さら入れない) */
const SESSION_END_PAUSE_WINDOW_SECONDS = 1800; // 30 分

/** MPC-BE の Web インターフェース (再生位置の取得に使う) */
const SESSION_END_MPC_VARIABLES_URL = 'http://localhost:13579/variables.html';

/** "YYYY-MM-DDTHH:MM" (秒・空白区切りも可) を unix 秒に。書式不正は null。 */
function session_end_parse_datetime($raw)
{
    $raw = trim((string)$raw);
    if ($raw === '' || !preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', $raw)) {
        return null;
    }
    $time = strtotime(str_replace('T', ' ', $raw));
    return $time === false ? null : $time;
}

/**
 * 登録された区切りの一覧 (日時の早い順)。日時が空・書式不正の行は除く。
 *
 * @return array[] [['slot' => int, 'end_at' => int, 'name' => string,
 *                   'limit' => bool, 'pause' => bool], ...]
 */
function session_end_list($config_ini)
{
    $list = [];
    for ($i = 1; $i <= SESSION_END_SLOTS; $i++) {
        $end_at = session_end_parse_datetime(urldecode((string)($config_ini["session_end{$i}_at"] ?? '')));
        if ($end_at === null) {
            continue;
        }
        $list[] = [
            'slot'   => $i,
            'end_at' => $end_at,
            'name'   => trim(urldecode((string)($config_ini["session_end{$i}_name"] ?? ''))),
            'limit'  => (($config_ini["session_end{$i}_limit"] ?? '') == 1),
            'pause'  => (($config_ini["session_end{$i}_pause"] ?? '') == 1),
        ];
    }
    usort($list, function ($a, $b) {
        return $a['end_at'] - $b['end_at'];
    });
    return $list;
}

/**
 * いま表示・判定に使う区切り (次の区切り)。これから来るいちばん近い区切りを返す。
 * どれも過ぎていれば、最後の区切りを過ぎて SESSION_END_EXPIRE_SECONDS までそれを返し、
 * その後や未設定なら null。
 *
 * @param array    $config_ini
 * @param int|null $now 現在時刻 (unix 秒)。省略時は time()
 * @return array|null session_end_list() の 1 要素
 */
function session_end_config($config_ini, $now = null)
{
    if ($now === null) {
        $now = time();
    }
    $list = session_end_list($config_ini);
    if (count($list) === 0) {
        return null;
    }
    foreach ($list as $entry) {
        if ($entry['end_at'] > $now) {
            return $entry;
        }
    }
    $last = $list[count($list) - 1];
    return ($now - $last['end_at'] <= SESSION_END_EXPIRE_SECONDS) ? $last : null;
}

/** 表示用の区切りの時刻。今日なら "22:00"、別の日なら "12/25 01:00"。 */
function session_end_label($end_at, $now)
{
    if (date('Y-m-d', $end_at) === date('Y-m-d', $now)) {
        return date('H:i', $end_at);
    }
    return date('n/j H:i', $end_at);
}

/** 断る理由の文に入れる区切りの呼び方。「休憩 (18:00)」/ 名前が無ければ「区切り (18:00)」。 */
function session_end_title($entry, $now)
{
    $label = session_end_label($entry['end_at'], $now);
    return ($entry['name'] !== '' ? $entry['name'] : '区切り') . ' (' . $label . ')';
}

/**
 * MPC-BE の再生位置と曲の長さ (ミリ秒)。取れなければ null。
 * 予約一覧の取得のたびに呼ばれるため、プロセス確認 (tasklist) はせず、
 * 短いタイムアウトで variables.html を直接読む (起動していなければ接続がすぐ断られる)。
 *
 * @return array|null ['position' => int, 'duration' => int]
 */
function session_end_mpc_position()
{
    if (!function_exists('curl_init')) {
        return null;
    }
    $ch = curl_init(SESSION_END_MPC_VARIABLES_URL);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, false);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 1);
    curl_setopt($ch, CURLOPT_TIMEOUT, 1);
    curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Connection: close']);
    // curl_close() は PHP 8.0 から何もせず、8.5 では非推奨の警告を出して JSON 応答を壊すため呼ばない
    // (ハンドルはこの関数を抜けると解放される)
    $html = curl_exec($ch);
    if (!is_string($html) || $html === '') {
        return null;
    }
    if (!preg_match('/<p id="position">(\d+)<\/p>/', $html, $pos)
        || !preg_match('/<p id="duration">(\d+)<\/p>/', $html, $dur)) {
        return null;
    }
    return ['position' => (int)$pos[1], 'duration' => (int)$dur[1]];
}

/**
 * 再生中の曲の残り秒数の見込み。再生中の予約が無い・長さ不明なら 0。
 * MPC-BE の曲の長さが予約の長さと合うとき (同じ曲を再生中) だけ再生位置を使い、
 * それ以外は予約の長さ全体を残りとする。
 */
function session_end_playing_remaining($db)
{
    $row = $db->query(
        "SELECT duration FROM requesttable WHERE nowplaying = '再生中' ORDER BY reqorder ASC LIMIT 1"
    )->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return 0;
    }
    $duration = max(0, (int)$row['duration']);
    if ($duration <= 0) {
        return 0;
    }
    $mpc = session_end_mpc_position();
    if ($mpc !== null && $mpc['duration'] > 0
        && abs($mpc['duration'] / 1000 - $duration) <= 5) {
        return max(0, (int)ceil(($mpc['duration'] - $mpc['position']) / 1000));
    }
    return $duration;
}

/**
 * 予約が全部終わるまでの見込み秒数 (再生中の曲の残り + 未再生の曲の長さの合計)。
 *
 * @param PDO      $db
 * @param int|null $exclude_id      数えない予約 (差し替え判定でその予約の今の長さを除く)
 * @param bool     $include_playing 再生中の曲の残りを含めるか
 */
function session_end_queue_seconds($db, $exclude_id = null, $include_playing = true)
{
    $sql = "SELECT COALESCE(SUM(duration), 0) FROM requesttable"
         . " WHERE nowplaying IN ('未再生', '1') AND duration > 0";
    if ($exclude_id !== null) {
        $sql .= ' AND id != ' . (int)$exclude_id;
    }
    $pending = (int)$db->query($sql)->fetchColumn();
    return $pending + ($include_playing ? session_end_playing_remaining($db) : 0);
}

/**
 * 予約一覧に載せる区切り (次の区切り) の情報。区切りが無効なら null。
 *
 * @return array|null [
 *   'end_at'        => int    区切りの日時 (unix 秒),
 *   'label'         => string 表示用の時刻 ("22:00" / 別の日は "12/25 01:00"),
 *   'name'          => string 区切りの名前 (「休憩」など。無ければ ""),
 *   'limit'         => bool   この区切りを超える予約を断るか,
 *   'seconds_left'  => int    区切りまでの秒数 (過ぎていれば負),
 *   'queue_seconds' => int    予約が全部終わるまでの見込み秒数 ]
 */
function session_end_summary($db, $config_ini)
{
    $now = time();
    $entry = session_end_config($config_ini, $now);
    if ($entry === null) {
        return null;
    }
    return [
        'end_at'        => $entry['end_at'],
        'label'         => session_end_label($entry['end_at'], $now),
        'name'          => $entry['name'],
        'limit'         => $entry['limit'],
        'seconds_left'  => $entry['end_at'] - $now,
        'queue_seconds' => session_end_queue_seconds($db),
    ];
}

/**
 * 新しい予約 (または予約の差し替え) が次の区切りを超えるときに断る理由を返す。
 * その区切りが「超える予約を断る」でない・区切りが無効・曲の長さ不明 (0) なら null (受け付ける)。
 *
 * @param PDO      $db
 * @param array    $config_ini
 * @param int      $duration   予約する曲の長さ (秒)
 * @param int|null $replace_id 差し替える予約の id (新規予約は null)
 * @return string|null 利用者向けの断る理由
 */
function session_end_reject_reason($db, $config_ini, $duration, $replace_id = null)
{
    $now = time();
    $entry = session_end_config($config_ini, $now);
    if ($entry === null || !$entry['limit'] || (int)$duration <= 0) {
        return null;
    }

    $include_playing = true;
    if ($replace_id !== null) {
        $stmt = $db->prepare('SELECT nowplaying FROM requesttable WHERE id = :id');
        $stmt->bindValue(':id', (int)$replace_id, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        $state = $row ? (string)$row['nowplaying'] : '';
        if ($state === '再生中' || $state === '再生開始待ち') {
            // 再生中の曲を差し替えると、その曲の残りの代わりに新しい曲が流れる
            $include_playing = false;
        } elseif ($state !== '未再生' && $state !== '1') {
            return null; // 再生済みの予約の差し替えは、これからの再生時間に影響しない
        }
    }

    $queue = session_end_queue_seconds($db, $replace_id, $include_playing);
    if ($now + $queue + (int)$duration <= $entry['end_at']) {
        return null;
    }

    $title = session_end_title($entry, $now);
    if ($now >= $entry['end_at']) {
        return $title . ' を過ぎているため、予約できません。';
    }
    $free = $entry['end_at'] - $now - $queue;
    if ($free <= 0) {
        return $title . ' までの時間がほかの予約で埋まっているため、予約できません。';
    }
    return $title . ' を超えるため、予約できません。'
        . '空きは約 ' . (int)floor($free / 60) . ' 分、この曲は約 ' . (int)ceil($duration / 60) . ' 分です。';
}

/**
 * 「小休止を入れる」区切りの時刻を過ぎていたら、再生中の曲の次に小休止を入れる。
 * 区切りの時刻から SESSION_END_PAUSE_WINDOW_SECONDS の間に一度だけ (区切りの日時ごとに
 * session_end_pause_log へ記録して二重に入れない)。予約一覧の取得と自動再生のループ
 * (manage-mpc.php の次の曲を選ぶ前) から呼ぶ。失敗しても呼び出し元の処理は止めない。
 *
 * @return int 入れた小休止の数
 */
function session_end_auto_pause($db, $config_ini)
{
    $now = time();
    $due = [];
    foreach (session_end_list($config_ini) as $entry) {
        if ($entry['pause'] && $entry['end_at'] <= $now
            && $now - $entry['end_at'] <= SESSION_END_PAUSE_WINDOW_SECONDS) {
            $due[] = $entry;
        }
    }
    if (count($due) === 0) {
        return 0; // ほとんどの呼び出しはここで終わる (DB を触らない)
    }

    $inserted = 0;
    foreach ($due as $entry) {
        $started = false;
        try {
            $db->exec('CREATE TABLE IF NOT EXISTS session_end_pause_log ('
                . 'end_at INTEGER PRIMARY KEY, request_id INTEGER, created_at INTEGER)');
            $db->exec('BEGIN IMMEDIATE');
            $started = true;
            $mark = $db->prepare('INSERT OR IGNORE INTO session_end_pause_log (end_at, created_at)'
                . ' VALUES (:end_at, :now)');
            $mark->bindValue(':end_at', $entry['end_at'], PDO::PARAM_INT);
            $mark->bindValue(':now', $now, PDO::PARAM_INT);
            $mark->execute();
            if ($mark->rowCount() !== 1) {
                $db->exec('COMMIT'); // ほかの呼び出しがもう入れた
                continue;
            }
            $id = session_end_insert_pause($db, $config_ini, $entry);
            $log = $db->prepare('UPDATE session_end_pause_log SET request_id = :id WHERE end_at = :end_at');
            $log->bindValue(':id', $id, PDO::PARAM_INT);
            $log->bindValue(':end_at', $entry['end_at'], PDO::PARAM_INT);
            $log->execute();
            $db->exec('COMMIT');
            $inserted++;
        } catch (Throwable $e) {
            if ($started) {
                try {
                    $db->exec('ROLLBACK');
                } catch (Throwable $e2) {
                    // 何もしない
                }
            }
            error_log('session_end_auto_pause: ' . $e->getMessage());
        }
    }
    if ($inserted > 0 && function_exists('notify_requestlist_update')) {
        notify_requestlist_update();
    }
    return $inserted;
}

/**
 * 小休止の予約を、次に再生される位置 (未再生の先頭) に入れて id を返す。
 * 未再生の先頭の reqorder を小休止に使い、それ以降を 1 つずつ後ろへずらす。
 * 呼び出し元でトランザクションを開始しておくこと。
 * 表示名は区切りの名前 (無ければ管理画面の「小休止リクエスト時のファイル名初期値」、それも無ければ「小休止」)。
 */
function session_end_insert_pause($db, $config_ini, $entry)
{
    $songfile = $entry['name'];
    if ($songfile === '') {
        $songfile = trim(urldecode((string)($config_ini['pause_default_filename'] ?? '')));
    }
    if ($songfile === '') {
        $songfile = '小休止';
    }
    $comment = trim(urldecode((string)($config_ini['pause_default_comment'] ?? '')));

    $min = $db->query("SELECT MIN(reqorder) FROM requesttable WHERE nowplaying IN ('未再生', '1')")
        ->fetchColumn();
    if ($min === null || $min === false) {
        $reqorder = (int)$db->query('SELECT COALESCE(MAX(reqorder), 0) FROM requesttable')->fetchColumn() + 1;
    } else {
        $reqorder = (int)$min;
        $shift = $db->prepare('UPDATE requesttable SET reqorder = reqorder + 1 WHERE reqorder >= :min');
        $shift->bindValue(':min', $reqorder, PDO::PARAM_INT);
        $shift->execute();
    }

    $stmt = $db->prepare('INSERT INTO requesttable'
        . ' (songfile, singer, comment, kind, fullpath, nowplaying, status, clientip, clientua,'
        . ' playtimes, secret, loop, keychange, track, pause, audiodelay, duration, volume, reqorder)'
        . " VALUES (:fn, '小休止', :comment, '小休止', '', '未再生', 'OK', '', '',"
        . ' 0, 0, 0, 0, 0, 0, 0, 0, 0, :reqorder)');
    $stmt->bindValue(':fn', $songfile);
    $stmt->bindValue(':comment', $comment);
    $stmt->bindValue(':reqorder', $reqorder, PDO::PARAM_INT);
    $stmt->execute();
    return (int)$db->lastInsertId();
}
