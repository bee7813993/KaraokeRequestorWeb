<?php
/**
 * function_admin_actions.php
 *
 * 管理者向けのリクエストリスト操作。設定画面 (init.php) のボタンと同じ処理を、
 * アプリ (ゆかナビ) の管理者設定 (/api/admin_action.php) からも呼べるよう関数にしたもの。
 *
 *   admin_action_list_clear        リクエストリストの全消去 (listclear.php と同じ)
 *   admin_action_reset_unplayed    全曲を未再生に戻す (delete.php の resetstatus と同じ)
 *   admin_action_update_durations  曲の長さを全件取り直す (update_duration_all.php と同じ)
 */

/**
 * リクエストリストを全消去する。
 * @return int 消した行数
 */
function admin_action_list_clear($db)
{
    return (int)$db->exec('DELETE FROM requesttable');
}

/**
 * すべての予約を未再生に戻す。
 * @return int 変えた行数
 */
function admin_action_reset_unplayed($db)
{
    $db->beginTransaction();
    try {
        $count = (int)$db->exec("UPDATE requesttable SET nowplaying = '未再生'");
        $db->commit();
    } catch (Exception $e) {
        $db->rollBack();
        throw $e;
    }
    return $count;
}

/**
 * リクエストリスト内の全曲の長さ (duration) を、ファイルを解析して取り直す。
 * ファイルが見つからない・長さが取れない行はスキップする。曲数が多いと時間がかかる。
 *
 * @return array ['updated' => int, 'skipped' => int]
 */
function admin_action_update_durations($db, $config_ini)
{
    require_once __DIR__ . '/func_audiotracklist.php';

    $lister_dbpath = '';
    if (array_key_exists('listerDBPATH', $config_ini)) {
        $lister_dbpath = urldecode($config_ini['listerDBPATH']);
    }

    $stmt = $db->query('SELECT id, songfile, fullpath, kind FROM requesttable ORDER BY id');
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();

    $updated = 0;
    $skipped = 0;
    $update_stmt = $db->prepare('UPDATE requesttable SET duration = :duration WHERE id = :id');

    foreach ($rows as $row) {
        if (empty($row['fullpath'])) {
            $skipped++;
            continue;
        }

        $fullpath_utf8 = '';
        get_fullfilename($row['fullpath'], $row['songfile'], $fullpath_utf8, $lister_dbpath);
        if (empty($fullpath_utf8)) {
            $skipped++;
            continue;
        }

        $details = getvideodetails($fullpath_utf8);
        if (!isset($details['duration_seconds']) || $details['duration_seconds'] <= 0) {
            $skipped++;
            continue;
        }

        $update_stmt->execute([
            ':duration' => $details['duration_seconds'],
            ':id'       => (int)$row['id'],
        ]);
        $updated++;
    }
    return ['updated' => $updated, 'skipped' => $skipped];
}
