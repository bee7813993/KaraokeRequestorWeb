<?php
/**
 * function_session_end.php
 *
 * 会の終わり (区切り) の時刻と、それまでに予約が収まるかの見込み。
 * 予約一覧 (build_requestlist_data) に載せる情報と、exec.php の受付判定で使う。
 *
 * 設定 (config.ini。管理画面 init.php の「会の終わり (区切り)」で変更する):
 *   session_end_at    区切りの日時 "YYYY-MM-DDTHH:MM" (URL エンコード済み)。空なら機能オフ
 *   session_end_limit 1 = 区切りを超える予約を断る / それ以外 = 残り時間の表示だけ
 *
 * 区切りを過ぎて SESSION_END_EXPIRE_SECONDS たった設定は無効として扱う
 * (前の会の設定が残ったまま、次の日の予約を止めてしまわないように)。
 *
 * 見込みの考え方:
 *   予約が全部終わるまでの秒数 = 再生中の曲の残り + 未再生の曲の長さの合計
 *   長さが分からない曲 (URL指定・小休止・解析できないファイル) は 0 秒として数える。
 *   再生中の曲の残りは MPC-BE の再生位置から求め、取れなければその曲の長さ全体とする。
 */

/** 区切りを過ぎてからこの秒数たつと、区切りの設定を無効として扱う */
const SESSION_END_EXPIRE_SECONDS = 10800; // 3 時間

/** MPC-BE の Web インターフェース (再生位置の取得に使う) */
const SESSION_END_MPC_VARIABLES_URL = 'http://localhost:13579/variables.html';

/**
 * 区切りの設定を返す。未設定・書式不正・期限切れは null。
 *
 * @param array    $config_ini
 * @param int|null $now 現在時刻 (unix 秒)。省略時は time()
 * @return array|null ['end_at' => int (unix 秒), 'limit' => bool]
 */
function session_end_config($config_ini, $now = null)
{
    $raw = isset($config_ini['session_end_at'])
        ? trim(urldecode((string)$config_ini['session_end_at'])) : '';
    if ($raw === '' || !preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', $raw)) {
        return null;
    }
    $end_at = strtotime(str_replace('T', ' ', $raw));
    if ($end_at === false) {
        return null;
    }
    if ($now === null) {
        $now = time();
    }
    if ($now - $end_at > SESSION_END_EXPIRE_SECONDS) {
        return null;
    }
    return [
        'end_at' => $end_at,
        'limit'  => (($config_ini['session_end_limit'] ?? '') == 1),
    ];
}

/** 表示用の区切りの時刻。今日なら "22:00"、別の日なら "12/25 01:00"。 */
function session_end_label($end_at, $now)
{
    if (date('Y-m-d', $end_at) === date('Y-m-d', $now)) {
        return date('H:i', $end_at);
    }
    return date('n/j H:i', $end_at);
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
 * 予約一覧に載せる区切りの情報。区切りが無効なら null。
 *
 * @return array|null [
 *   'end_at'        => int    区切りの日時 (unix 秒),
 *   'label'         => string 表示用の時刻 ("22:00" / 別の日は "12/25 01:00"),
 *   'limit'         => bool   区切りを超える予約を断るか,
 *   'seconds_left'  => int    区切りまでの秒数 (過ぎていれば負),
 *   'queue_seconds' => int    予約が全部終わるまでの見込み秒数 ]
 */
function session_end_summary($db, $config_ini)
{
    $now = time();
    $cfg = session_end_config($config_ini, $now);
    if ($cfg === null) {
        return null;
    }
    return [
        'end_at'        => $cfg['end_at'],
        'label'         => session_end_label($cfg['end_at'], $now),
        'limit'         => $cfg['limit'],
        'seconds_left'  => $cfg['end_at'] - $now,
        'queue_seconds' => session_end_queue_seconds($db),
    ];
}

/**
 * 新しい予約 (または予約の差し替え) が区切りを超えるときに断る理由を返す。
 * 「超える予約を断る」が無効・区切りが無効・曲の長さ不明 (0) なら null (受け付ける)。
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
    $cfg = session_end_config($config_ini, $now);
    if ($cfg === null || !$cfg['limit'] || (int)$duration <= 0) {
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
    if ($now + $queue + (int)$duration <= $cfg['end_at']) {
        return null;
    }

    $label = session_end_label($cfg['end_at'], $now);
    if ($now >= $cfg['end_at']) {
        return '区切り (' . $label . ') を過ぎているため、予約できません。';
    }
    $free = $cfg['end_at'] - $now - $queue;
    if ($free <= 0) {
        return '区切り (' . $label . ') までの時間がほかの予約で埋まっているため、予約できません。';
    }
    return '区切り (' . $label . ') を超えるため、予約できません。'
        . '空きは約 ' . (int)floor($free / 60) . ' 分、この曲は約 ' . (int)ceil($duration / 60) . ' 分です。';
}
