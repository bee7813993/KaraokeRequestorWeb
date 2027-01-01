<?php
/**
 * /api/admin_config.php
 *
 * 管理者設定 (アプリ「ゆかナビ」の管理者設定画面から使う)。設定画面 (init.php) と同じ
 * config.ini を読み書きする。認証は設定画面と同じ (Basic 認証 admin + 設定画面パスワード。
 * /api/_admin.php 参照)。項目の分類・見出し・説明・種類は admin_settings_schema.php で決める。
 *
 * GET:  { "ok":true, "data": { "groups":[...], "actions":[...] } }
 *   groups[]: { id, title, description, items[] }
 *   items[]:  { key, type, label, help, section, value, choices?, min?, max?, step?, placeholder?,
 *               is_set?, max_length?, role? }
 *     type: bool / choice / text / textarea / number / range / color / datetime / path / command / secret
 *     value: bool は true/false、number・range は数、それ以外は文字 (URL デコード済み)
 *            secret (パスワード類) は今の値を返さず常に ""。設定済みかどうかは is_set で返す
 *     role: 変えたときにアプリ側の保存も合わせる項目 (admin_password / easyauth_word)
 *   actions[]: { id, label, description, confirm, danger, long_running } (/api/admin_action.php で実行)
 *
 * POST values={"key": 値, ...} (JSON。変えた項目だけ):
 *   項目の定義に無いキー・形の合わない値は 400 で全体を断る (一部だけ保存はしない)。
 *   secret は新しい値を送ると変更、"" を送ると消去。
 *   簡易認証を有効にすると、要求した端末のキーワード (easypass) では入れなくなるときは断る
 *   (その端末から管理者設定にも戻れなくなるため)。キーワードを一緒に変えるなら受け付ける。
 *   保存後は GET と同じ応答を返す。
 */
require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/_admin.php';
require_once __DIR__ . '/../admin_settings_schema.php';

api_require_admin();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $values = json_decode((string)api_param('values', ''), true);
    if (!is_array($values) || count($values) === 0) {
        api_error('保存する設定がありません');
    }
    $errors = [];
    $changes = admin_settings_encode_values($values, $config_ini, $errors);
    if (count($errors) > 0) {
        api_error(implode(' / ', $errors));
    }
    if (admin_settings_easyauth_locks_out($changes, $easyauth)) {
        api_error('簡易認証を「使用する」にすると、この端末から入れなくなります。'
            . '簡易認証キーワードも一緒に設定してください');
    }
    try {
        api_admin_quietly(function () use ($changes, $configfile) {
            global $config_ini;
            // config.ini の保存されたままの内容に変更を重ねて書き直す。読み込み後の $config_ini
            // (Google 同期の値が URL デコード済み・playerpath などの派生キー入り) を書くと、
            // 保存の形が崩れるため使わない。読めないときは書かない (設定を消さない)
            if (file_exists($configfile)) {
                $base = @parse_ini_file($configfile);
                if (!is_array($base)) {
                    throw new RuntimeException('config.ini を読めないため保存しませんでした');
                }
                // まだ保存されていないキー (ini.ini の書き直しに使う commentroom など) は、
                // 読み込み時の既定値で埋める (保存済みの値が優先)
                $base = $base + config_ini_for_save($config_ini);
            } else {
                $base = config_ini_for_save($config_ini); // まだ無いときは設定画面と同じく既定値から作る
            }
            writeconfig2ini(array_merge($base, $changes), $configfile);
            $config_ini = readconfig_array();
        });
    } catch (RuntimeException $e) {
        api_error($e->getMessage(), 500);
    }
}

api_ok(admin_settings_response($config_ini));
