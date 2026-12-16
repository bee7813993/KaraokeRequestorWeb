<?php
/**
 * /api/_admin.php
 *
 * 管理者向け API (/api/admin_*.php) の共通処理。_common.php の後に require_once する。
 *
 * 認証は設定画面 (init.php) と同じ: Basic 認証のユーザー名 admin と、設定画面パスワード
 * (config.ini の configpass。空なら何でも通る) を ConfigAuth::check_auth で確かめる。
 * サーバー PC 上のブラウザ等からのアクセスはパスワードを省略できる (check_auth の判定)。
 *
 * 注意: commonfunc.php はユーザー名が admin なら管理者扱い ($user) にするが、パスワードは
 * 見ていない。管理者 API はここで必ずパスワードを確かめる。
 */
require_once __DIR__ . '/../configauth_class.php';

/** 管理者の認証 (Basic 認証 admin + 設定画面パスワード) が通っているか。 */
function api_is_admin()
{
    $auth_user = isset($_SERVER['PHP_AUTH_USER']) ? $_SERVER['PHP_AUTH_USER'] : '';
    if ($auth_user !== 'admin') {
        return false;
    }
    $configauth = new ConfigAuth();
    return $configauth->check_auth($_SERVER['PHP_AUTH_PW'] ?? '');
}

/** 管理者でなければ 401 の JSON を返して終了する。 */
function api_require_admin()
{
    if (!api_is_admin()) {
        // WWW-Authenticate は付けない (ブラウザの認証ダイアログを出さない)
        api_error('管理者のパスワードが違います', 401);
    }
}

/**
 * 関数の中で print された文 (ini.ini を開けないときの警告など) を JSON 応答に混ぜないよう、
 * 出力を捕まえて捨てる。捕まえた文は error_log に残す。
 *
 * @param callable $fn
 * @return mixed $fn の戻り値
 */
function api_admin_quietly($fn)
{
    ob_start();
    try {
        $result = $fn();
    } finally {
        $stray = trim((string)ob_get_clean());
        if ($stray !== '') {
            error_log('admin api output: ' . mb_substr($stray, 0, 500));
        }
    }
    return $result;
}
