<?php
/**
 * /api/admin_action.php
 *
 * 管理者向けのリクエストリスト操作 (アプリ「ゆかナビ」の管理者設定から使う)。
 * 認証は設定画面と同じ (Basic 認証 admin + 設定画面パスワード。/api/_admin.php 参照)。
 *
 * パラメータ (POST):
 *   action  list_clear        リクエストリストの全消去 (取り消せない)
 *           reset_unplayed    全曲を未再生に戻す
 *           update_durations  曲の長さを全件取り直す (曲数が多いと時間がかかる)
 *
 * 応答: { "ok":true, "data": { "action":"...", "message":"利用者向けの結果の文", ... } }
 *   list_clear: deleted / reset_unplayed: updated / update_durations: updated, skipped
 * 一覧の画面 (アプリ・Web) には予約一覧の更新通知を送る。
 */
require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/_admin.php';
require_once __DIR__ . '/../function_admin_actions.php';

api_require_admin();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    api_error('POST で送ってください', 405);
}

$action = (string)api_param('action', '');

try {
    switch ($action) {
        case 'list_clear':
            $deleted = admin_action_list_clear($db);
            $data = ['action' => $action, 'deleted' => $deleted,
                'message' => 'リクエストリストを消去しました (' . $deleted . ' 件)'];
            break;
        case 'reset_unplayed':
            $updated = admin_action_reset_unplayed($db);
            $data = ['action' => $action, 'updated' => $updated,
                'message' => 'すべての予約を未再生に戻しました (' . $updated . ' 件)'];
            break;
        case 'update_durations':
            // 曲数が多いと時間がかかるため、PHP の実行時間の上限を外す
            @set_time_limit(0);
            $result = api_admin_quietly(function () use ($db, $config_ini) {
                return admin_action_update_durations($db, $config_ini);
            });
            $data = ['action' => $action, 'updated' => $result['updated'], 'skipped' => $result['skipped'],
                'message' => '曲の長さを取り直しました (更新 ' . $result['updated'] . ' 件 / スキップ '
                    . $result['skipped'] . ' 件)'];
            break;
        default:
            api_error('不明な操作です: ' . $action);
    }
} catch (PDOException $e) {
    api_error('DB error', 500);
}

if (function_exists('notify_requestlist_update')) {
    notify_requestlist_update();
}
api_ok($data);
