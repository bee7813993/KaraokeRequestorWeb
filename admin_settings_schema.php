<?php
/**
 * admin_settings_schema.php
 *
 * アプリ (ゆかナビ) の管理者設定に出す項目の定義と、config.ini の値との読み書き。
 * /api/admin_config.php が使う。設定画面 (init.php) の項目を、運営で使う場面ごとに分類し直したもの。
 * アプリは返した順・分類のとおりに並べるので、項目を足すときはここに書けばアプリの更新は要らない。
 *
 * 項目の書き方 (admin_settings_groups の items):
 *   key      config.ini のキー
 *   type     bool / choice / text / textarea / number / range / color / datetime / path / command / secret
 *   label    見出し / help 説明 (任意) / section 分類の中の小見出し (任意)
 *   default  config.ini にキーが無いときの値 (設定画面の表示と同じにする)
 *   bool:    on / off = 保存する値 (既定 '1' / '2')。on と同じ値ならオン。
 *            labels = [オンの表示名, オフの表示名] (任意。アプリの切り替えの文字)
 *   choice:  choices = [保存する値 => 表示名, ...]
 *   number / range: min / max / step
 *   secret:  パスワード類。今の値はアプリへ返さず、設定済みかどうかだけを返す。
 *            chars = 使える文字 ('word' 半角英数字と . _ - / 'ascii' 空白以外の半角文字)、
 *            max_length = 長さの上限
 *   role     変えたときにアプリ側の保存も合わせる項目の印 (任意)
 *            admin_password (設定画面パスワード) / easyauth_word (簡易認証キーワード)
 *   placeholder (任意)
 *
 * 値は config.ini に URL エンコードして保存する (設定画面の保存と同じ)。
 */

/** リクエストリストの操作 (/api/admin_action.php の action) */
function admin_settings_actions()
{
    return [
        [
            'id' => 'reset_unplayed',
            'label' => 'すべての予約を未再生に戻す',
            'description' => '再生済み・再生中の予約も、すべて未再生に戻します。',
            'confirm' => 'すべての予約を未再生に戻します。よろしいですか？',
            'danger' => false,
            'long_running' => false,
        ],
        [
            'id' => 'update_durations',
            'label' => '曲の長さを取り直す',
            'description' => 'リクエストリストの全曲の長さを、ファイルから取り直します。'
                . '残り時間の表示に使います。曲が多いと時間がかかります。',
            'confirm' => 'リクエストリストの全曲の長さを取り直します。曲が多いと時間がかかります。実行しますか？',
            'danger' => false,
            'long_running' => true,
        ],
        [
            'id' => 'list_clear',
            'label' => 'リクエストリストを全部消す',
            'description' => 'すべての予約を消します。元に戻せません。',
            'confirm' => 'リクエストリストのすべての予約を消します。元に戻せません。本当に消しますか？',
            'danger' => true,
            'long_running' => false,
        ],
    ];
}

/** 項目の定義を key から引けるようにした表 */
function admin_settings_items_by_key()
{
    $map = [];
    foreach (admin_settings_groups() as $group) {
        foreach ($group['items'] as $item) {
            $map[$item['key']] = $item;
        }
    }
    return $map;
}

/** config.ini の今の値 (URL デコード済みの文字。キーが無ければ null) */
function admin_settings_raw($config_ini, $key)
{
    if (!array_key_exists($key, $config_ini) || is_array($config_ini[$key])) {
        return null;
    }
    return urldecode((string)$config_ini[$key]);
}

/** 項目の今の値 (アプリへ返す形: bool は true/false、number・range は数、それ以外は文字) */
function admin_settings_value($item, $config_ini)
{
    if ($item['type'] === 'secret') {
        return ''; // パスワード類の値は返さない (admin_settings_is_set で設定済みかだけ返す)
    }
    if (isset($item['read']) && is_callable($item['read'])) {
        return call_user_func($item['read'], $config_ini, $item);
    }
    $raw = admin_settings_raw($config_ini, $item['key']);
    switch ($item['type']) {
        case 'bool':
            if ($raw === null) {
                return (bool)($item['default'] ?? false);
            }
            return (string)$raw === (string)($item['on'] ?? '1');
        case 'number':
        case 'range':
            if ($raw === null || !is_numeric($raw)) {
                return isset($item['default']) ? (int)$item['default'] : 0;
            }
            return (int)$raw;
        case 'choice':
            // 選択肢に無い値 (旧版の値・既定値の 0 など) は、設定画面と同じく既定の選択として見せる
            if ($raw === null || !array_key_exists($raw, $item['choices'])) {
                return (string)($item['default'] ?? '');
            }
            return $raw;
        default:
            if ($raw === null) {
                return isset($item['default']) ? (string)$item['default'] : '';
            }
            return $raw;
    }
}

/** パスワード類の項目が設定済みか (照合する側と同じく、空と "0" は未設定) */
function admin_settings_is_set($item, $config_ini)
{
    return isset($config_ini[$item['key']]) && !is_array($config_ini[$item['key']])
        && !empty($config_ini[$item['key']]);
}

/**
 * パスワード類の新しい値を確かめる。使えないときは理由、使えるなら null。
 *
 * 設定画面パスワードと簡易認証キーワードは、保存した URL エンコード済みの文字とそのまま
 * 比べているため、エンコードで変わらない文字 (word) だけを受け付ける。
 * また config.ini の読み込みは none / off / yes などの言葉を空や 1 に変えるので、
 * 書いて読み直しても同じ値になるかを確かめる (空になると、認証なしの状態になってしまう)。
 */
function admin_settings_secret_problem($item, $value)
{
    $word = ($item['chars'] ?? 'word') === 'word';
    if (!preg_match($word ? '/^[A-Za-z0-9._-]+$/D' : '/^[\x21-\x7E]+$/D', $value)) {
        return $word ? '使えるのは半角の英数字と . _ - だけです' : '使えるのは空白以外の半角文字だけです';
    }
    if (isset($item['max_length']) && strlen($value) > $item['max_length']) {
        return $item['max_length'] . ' 文字までにしてください';
    }
    $stored = urlencode($value);
    $reread = @parse_ini_string('v=' . $stored);
    if (empty($stored) || !is_array($reread) || ($reread['v'] ?? null) !== $stored) {
        return 'この言葉は使えません。別の値にしてください';
    }
    return null;
}

/**
 * 簡易認証を有効にする変更で、要求した端末が入れなくなるか。
 * キーワードを一緒に変えるときは、アプリが新しいキーワードに合わせるので止めない。
 *
 * @param array    $changes  admin_settings_encode_values の結果
 * @param EasyAuth $easyauth
 */
function admin_settings_easyauth_locks_out($changes, $easyauth)
{
    if (($changes['useeasyauth'] ?? '') != 1 || array_key_exists('useeasyauth_word', $changes)) {
        return false;
    }
    if (($_SERVER['SERVER_NAME'] ?? '') === 'localhost') {
        return false; // localhost でのアクセスは簡易認証を通らない (EasyAuth と同じ)
    }
    return !$easyauth->check_easypassword((string)($_REQUEST['easypass'] ?? ''));
}

/**
 * アプリから来た値を確かめて、config.ini に書く値 (URL エンコード済み) にする。
 * 形の合わない値・定義に無いキーは $errors に理由を足す。
 *
 * @return array config.ini のキー => 保存する値
 */
function admin_settings_encode_values($values, $config_ini, &$errors)
{
    $items = admin_settings_items_by_key();
    $changes = [];
    foreach ($values as $key => $value) {
        if (!isset($items[$key])) {
            $errors[] = '変えられない設定です: ' . $key;
            continue;
        }
        $item = $items[$key];
        // 同じ見出しが小見出しごとにある項目 (区切りの「日時」など) は、小見出しも付けて伝える
        $label = (!empty($item['section']) ? $item['section'] . ' の ' : '') . $item['label'];
        $stored = null;
        switch ($item['type']) {
            case 'bool':
                if (!is_bool($value)) {
                    $errors[] = $label . ': オン・オフで指定してください';
                    continue 2;
                }
                $stored = $value ? (string)($item['on'] ?? '1') : (string)($item['off'] ?? '2');
                break;
            case 'choice':
                $value = (string)$value;
                if (!array_key_exists($value, $item['choices'])) {
                    $errors[] = $label . ': 選べない値です';
                    continue 2;
                }
                $stored = $value;
                break;
            case 'number':
            case 'range':
                if (!is_numeric($value) || (int)$value != $value) {
                    $errors[] = $label . ': 整数で指定してください';
                    continue 2;
                }
                $value = (int)$value;
                if ((isset($item['min']) && $value < $item['min']) || (isset($item['max']) && $value > $item['max'])) {
                    $errors[] = $label . ': ' . ($item['min'] ?? '') . '〜' . ($item['max'] ?? '') . ' で指定してください';
                    continue 2;
                }
                $stored = (string)$value;
                break;
            case 'color':
                $value = trim((string)$value);
                if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $value)) {
                    $errors[] = $label . ': #RRGGBB の形で指定してください';
                    continue 2;
                }
                $stored = $value;
                break;
            case 'datetime':
                $value = trim((string)$value);
                if ($value !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value)) {
                    $errors[] = $label . ': 2026-12-24T22:00 の形で指定してください';
                    continue 2;
                }
                $stored = $value;
                break;
            case 'secret':
                if (!is_string($value)) {
                    $errors[] = $label . ': 文字で指定してください';
                    continue 2;
                }
                if ($value !== '') { // 空は消去
                    $problem = admin_settings_secret_problem($item, $value);
                    if ($problem !== null) {
                        $errors[] = $label . ': ' . $problem;
                        continue 2;
                    }
                }
                $stored = $value;
                break;
            default: // text / textarea / path / command
                if (!is_string($value)) {
                    $errors[] = $label . ': 文字で指定してください';
                    continue 2;
                }
                if ($item['type'] !== 'textarea') {
                    $value = str_replace(["\r", "\n"], '', $value); // 1 行の設定に改行を入れない
                }
                $stored = $value;
                break;
        }

        if (isset($item['write']) && is_callable($item['write'])) {
            // 保存すると別のキーも変わる項目 (UI v2 など)
            foreach (call_user_func($item['write'], $stored, $config_ini, $item) as $k => $v) {
                $changes[$k] = urlencode((string)$v);
            }
        } else {
            $changes[$key] = urlencode($stored);
        }
    }
    return $changes;
}

/** /api/admin_config.php の応答 (分類・項目と今の値・操作) */
function admin_settings_response($config_ini)
{
    $groups = [];
    foreach (admin_settings_groups() as $group) {
        $items = [];
        foreach ($group['items'] as $item) {
            $out = [
                'key'     => $item['key'],
                'type'    => $item['type'],
                'label'   => $item['label'],
                'help'    => $item['help'] ?? '',
                'section' => $item['section'] ?? '',
                'value'   => admin_settings_value($item, $config_ini),
            ];
            if ($item['type'] === 'choice') {
                $out['choices'] = [];
                foreach ($item['choices'] as $value => $label) {
                    $out['choices'][] = ['value' => (string)$value, 'label' => $label];
                }
            }
            if ($item['type'] === 'bool' && isset($item['labels'])) {
                $out['choices'] = [
                    ['value' => (string)($item['on'] ?? '1'), 'label' => $item['labels'][0]],
                    ['value' => (string)($item['off'] ?? '2'), 'label' => $item['labels'][1]],
                ];
            }
            if ($item['type'] === 'secret') {
                $out['is_set'] = admin_settings_is_set($item, $config_ini);
            }
            foreach (['min', 'max', 'step', 'placeholder', 'max_length', 'role'] as $opt) {
                if (isset($item[$opt])) {
                    $out[$opt] = $item[$opt];
                }
            }
            $items[] = $out;
        }
        $groups[] = [
            'id'          => $group['id'],
            'title'       => $group['title'],
            'description' => $group['description'] ?? '',
            'items'       => $items,
        ];
    }
    return ['groups' => $groups, 'actions' => admin_settings_actions()];
}

/*
 * ---- 項目の定義 ----
 * admin_settings_groups() は設定画面 (init.php) の各項目の値・既定値に合わせて書く。
 */
require_once __DIR__ . '/admin_settings_groups.php';
