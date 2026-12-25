<?php
/**
 * /api/autoplay.php
 *
 * 自動再生プログラム (設定の「自動再生プログラム」) の状態と開始・停止。アプリ (ゆかナビ) の
 * リモコンと管理者設定から使う。処理は Web の自動起動プログラム制御 (autoplayctrl.php) と同じ。
 *
 * 操作できる人は Web 版のプレイヤー操作の画面と同じ: 管理者 (Basic 認証 admin + 設定画面
 * パスワード。/api/_admin.php 参照) か、設定の「自動再生制御の一般ユーザーへの公開」
 * (autoplay_show) が有効なら誰でも。状態の取得は誰でもできる。
 *
 * GET:  { "ok":true, "data": { "available":bool, "running":bool, "can_control":bool } }
 *   available   この環境で使えるか (Windows で、自動再生プログラムが設定されている)
 *   running     動いているか (available でなければ false)
 *   can_control この要求の人が開始・停止できるか
 * POST action=start|stop: 開始・停止して、そのあとの状態を GET と同じ形で返す (+ message)。
 *   使えない環境は 400、操作できない人は 403。
 */
require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/_admin.php';
require_once __DIR__ . '/../function_autoplay.php';

$available = autoplay_available($config_ini);
$can_control = (($config_ini['autoplay_show'] ?? '') == 1) || api_is_admin();

/** 状態が want になるまで少し待つ (起動・停止はすぐには反映されないため)。 */
function api_autoplay_wait($want, $seconds)
{
    $until = microtime(true) + $seconds;
    do {
        $running = checkautoplay() != 0;
        if ($running === $want) {
            return $running;
        }
        usleep(500000);
    } while (microtime(true) < $until);
    return checkautoplay() != 0;
}

$message = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = (string)api_param('action', '');
    if ($action !== 'start' && $action !== 'stop') {
        api_error('不明な操作です: ' . $action);
    }
    if (!$available) {
        api_error('このゆかりでは自動再生を使えません (自動再生プログラムが設定されていません)');
    }
    if (!$can_control) {
        api_error('自動再生を操作できるのは管理者だけです', 403);
    }
    if ($action === 'start') {
        if (checkautoplay() == 0) {
            autoplay_request_start();
        }
        $running = api_autoplay_wait(true, 6);
        $message = $running ? '自動再生を開始しました' : '自動再生の開始を指示しました (起動を確かめられませんでした)';
    } else {
        stopautoplaywithcheck();
        $running = api_autoplay_wait(false, 4);
        $message = $running ? '自動再生を止められませんでした' : '自動再生を停止しました';
    }
    api_ok(['available' => $available, 'running' => $running, 'can_control' => $can_control,
        'message' => $message]);
}

api_ok([
    'available'   => $available,
    'running'     => $available && checkautoplay() != 0,
    'can_control' => $can_control,
]);
