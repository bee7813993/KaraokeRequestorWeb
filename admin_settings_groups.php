<?php
/**
 * admin_settings_groups.php
 *
 * アプリ (ゆかナビ) の管理者設定に出す項目の一覧 (書き方は admin_settings_schema.php の先頭)。
 * 値・既定値は設定画面 (init.php) と kara_config.php の既定値に合わせている。
 *
 * アプリには出さない設定 (設定画面 (Web) で変える):
 *   - 一覧の形の設定: 別部屋URL (roomno / roomurl / roomurlshow)、ピックアップ曲リスト
 *     (limitlistname / limitlistfile)、検索画面に表示する項目と並び順 (searchitem / searchitem_o)
 *   - 背景画像の登録・削除 (bgimage / bgimage_mobile)
 */

/** 区切り (会の終わり) の 1 行分の項目 */
function admin_settings_session_end_items($n)
{
    $section = '区切り ' . $n;
    return [
        ['key' => "session_end{$n}_at", 'type' => 'datetime', 'section' => $section,
            'label' => '日時', 'help' => $n === 1 ? '空欄にするとこの区切りは使いません。' : '',
            'default' => ''],
        ['key' => "session_end{$n}_name", 'type' => 'text', 'section' => $section,
            'label' => '名前 (任意)', 'placeholder' => '休憩・終了など', 'default' => ''],
        ['key' => "session_end{$n}_limit", 'type' => 'bool', 'section' => $section,
            'label' => 'この区切りを超える予約',
            'labels' => ['断る', '受け付ける'], 'default' => false],
        ['key' => "session_end{$n}_pause", 'type' => 'bool', 'section' => $section,
            'label' => 'この時刻に小休止を入れる',
            'labels' => ['入れる', '入れない'], 'default' => false],
    ];
}

/** Google 同期の値 (kara_config.php が読み込み時にデコード済みなので、もう一度デコードしない) */
function admin_settings_read_google($config_ini, $item)
{
    return (string)($config_ini[$item['key']] ?? '');
}

function admin_settings_groups()
{
    $session_items = [];
    for ($n = 1; $n <= 5; $n++) {
        $session_items = array_merge($session_items, admin_settings_session_end_items($n));
    }

    // 外観プリセット: css/themes/skins/*.css (サーバーにあるもの) + 標準
    $skin_choices = ['default' => '標準'];
    if (function_exists('get_ui_skin_list')) {
        foreach (get_ui_skin_list() as $slug => $skin) {
            if ($slug !== 'default') {
                $skin_choices[$slug] = $skin['name'];
            }
        }
    }

    return [
        [
            'id' => 'session',
            'title' => '会の区切り',
            'description' => '休憩や会の終わりの日時を 5 つまで登録できます。予約一覧に、次の区切りまでの'
                . '残り時間と、予約が収まるかの見込みを出します。区切りを過ぎると次の区切りに切り替わり、'
                . '最後の区切りは過ぎて 3 時間たつと表示しなくなります。',
            'items' => $session_items,
        ],
        [
            'id' => 'request',
            'title' => '予約のルール',
            'description' => '名無しでの予約・小休止・予約の並び順など、予約の受け付け方。',
            'items' => [
                ['key' => 'nonamerequest', 'type' => 'bool', 'label' => '名無しでの予約',
                    'labels' => ['許可する', '許可しない'], 'default' => false],
                ['key' => 'nonameusername', 'type' => 'text', 'label' => '名無しで予約したときの表示名',
                    'default' => '名無しさん'],
                ['key' => 'request_automove', 'type' => 'bool', 'section' => '順番ピッタリ移動',
                    'label' => '予約したときの順番ピッタリ移動',
                    'help' => '予約したとき、今までの順番を考えた場所に自動で移します。オフでは一番上 (最後に再生) に入ります。',
                    'labels' => ['有効', '無効'], 'default' => true],
                ['key' => 'request_automove_reset', 'type' => 'bool', 'section' => '順番ピッタリ移動',
                    'label' => '小休止で周をリセット',
                    'help' => '小休止のあとを 1 周目として数え直します。',
                    'labels' => ['有効', '無効'], 'default' => true],
                ['key' => 'request_automove_midjoin_first', 'type' => 'bool', 'section' => '順番ピッタリ移動',
                    'label' => '途中参加の人を早い周へ',
                    'help' => '有効にすると、途中から参加した人の予約をできるだけ早い周に入れます。'
                        . '無効 (標準) では、その人が最後に歌った周の次に入れます。',
                    'labels' => ['有効', '無効'], 'default' => false],
                ['key' => 'reorder_played_adminonly', 'type' => 'choice', 'section' => '順番ピッタリ移動',
                    'label' => '再生済み・再生中の曲を並べ替えで動かせる人',
                    'help' => '予約一覧のドラッグ並べ替えで、再生済み・再生中の曲を動かせる人です。',
                    'choices' => ['2' => '全員', '1' => '管理者のみ'], 'default' => '2'],
                ['key' => 'useuserpause', 'type' => 'bool', 'section' => '小休止',
                    'label' => '小休止の予約を管理者以外にも許可',
                    'help' => '一般の人も小休止を予約一覧に入れられるようにします。',
                    'labels' => ['許可する', '許可しない'], 'default' => false],
                ['key' => 'pause_default_filename', 'type' => 'text', 'section' => '小休止',
                    'label' => '小休止の表示名の初期値', 'default' => ''],
                ['key' => 'pause_default_comment', 'type' => 'text', 'section' => '小休止',
                    'label' => '小休止のコメントの初期値', 'default' => ''],
                ['key' => 'requestcomment', 'type' => 'textarea', 'section' => '予約の画面',
                    'label' => 'コメント欄の説明書き',
                    'default' => '曲への思い入れとか雑談とかどうぞ'],
                ['key' => 'usehaishin', 'type' => 'bool', 'section' => '予約の画面',
                    'label' => 'カラオケ配信の予約を受け付ける',
                    'labels' => ['受け付ける', '受け付けない'], 'default' => true],
                ['key' => 'useotherplayer', 'type' => 'bool', 'section' => '予約の画面',
                    'label' => '別プレーヤーでの再生を選べるようにする',
                    'help' => '予約の画面に項目を出します。別プレーヤーの曲は、終わったら「曲終了」を押す必要があります。'
                        . 'プレーヤーのパスは「PC の設定」で。',
                    'labels' => ['使用する', '使用しない'], 'default' => false],
                ['key' => 'otherplayer_disc', 'type' => 'text', 'section' => '予約の画面',
                    'label' => '別プレーヤーの項目の説明文', 'default' => '',
                    'placeholder' => '別プレイヤー再生'],
            ],
        ],
        [
            'id' => 'list',
            'title' => '予約一覧とお知らせ',
            'description' => '予約一覧の表示と、トップ・検索画面に出すお知らせ。',
            'items' => [
                ['key' => 'noticeof_listpage', 'type' => 'textarea', 'section' => 'お知らせ',
                    'label' => '予約一覧 (トップ) に出すお知らせ',
                    'help' => 'HTML も書けます。「#yukarihost#」はホスト名に置き換わります。', 'default' => ''],
                ['key' => 'noticeof_searchpage', 'type' => 'textarea', 'section' => 'お知らせ',
                    'label' => '検索画面に出すお知らせ',
                    'help' => 'HTML も書けます。「#yukarihost#」はホスト名に置き換わります。'
                        . '検索画面の表示項目で「検索画面表示メッセージ」を出しているときに表示されます。',
                    'default' => ''],
                ['key' => 'secret_display_text', 'type' => 'text', 'section' => '予約一覧',
                    'label' => 'シークレット予約の表示',
                    'help' => '未再生のシークレット予約の曲名の代わりに出す文です。',
                    'default' => 'ヒ・ミ・ツ♪(シークレットリクエスト)'],
                ['key' => 'requestlistactivereload', 'type' => 'bool', 'section' => '予約一覧',
                    'label' => '予約一覧の即時リロード',
                    'help' => '予約一覧が変わったときだけすぐ読み直します。定期的な読み直しより通信量が減ります。'
                        . '有効のときは下の「リロード間隔」は使いません。',
                    'labels' => ['使用する', '使用しない'], 'default' => true],
                ['key' => 'reloadtime', 'type' => 'number', 'section' => '予約一覧',
                    'label' => '予約一覧のリロード間隔 (秒)',
                    'help' => '0 でリロードしません。大きくするとオンライン接続のときの通信量が減ります。',
                    'min' => 0, 'max' => 3600, 'default' => 20],
                ['key' => 'requestlist_num', 'type' => 'number', 'section' => '予約一覧',
                    'label' => '予約一覧に一度に出す件数',
                    'help' => '0 で全件。小さくするとオンライン接続のときの通信量が減ります。',
                    'min' => 0, 'max' => 10000, 'default' => 10],
                ['key' => 'usesimplelist', 'type' => 'bool', 'section' => '予約一覧',
                    'label' => '公開用シンプル予約一覧',
                    'labels' => ['使用する', '使用しない'], 'default' => true],
                ['key' => 'usev2ui', 'type' => 'bool', 'section' => 'Web 版',
                    'label' => 'UI v2 (Web 版の新しいデザイン)',
                    'help' => '予約一覧・検索画面をまとめて v2 デザイン (スマホ向け) に切り替えます。',
                    'labels' => ['使用する', '使用しない'], 'default' => true,
                    'read' => function ($config_ini, $item) {
                        return (($config_ini['usenewrequestlist'] ?? '1') == 1)
                            || (($config_ini['usenewsearchui'] ?? '1') == 1);
                    },
                    // 設定画面と同じく、新しい予約一覧と検索画面の 2 つのキーにする (オフの値が違う)
                    'write' => function ($stored, $config_ini, $item) {
                        $on = ($stored === '1');
                        return ['usenewrequestlist' => $on ? '1' : '0', 'usenewsearchui' => $on ? '1' : '2'];
                    },
                    'on' => '1', 'off' => '0'],
                ['key' => 'show_yukanavi_link', 'type' => 'bool', 'section' => 'Web 版',
                    'label' => '接続情報ページにアプリの案内を出す',
                    'help' => '接続情報ページに、ゆかナビの入手用 QR コードとリンクを出します。',
                    'labels' => ['表示する', '表示しない'], 'default' => true],
                ['key' => 'useposttwitter', 'type' => 'bool', 'section' => 'Web 版',
                    'label' => 'X (Twitter) 投稿リンク',
                    'labels' => ['表示する', '表示しない'], 'default' => true],
            ],
        ],
        [
            'id' => 'search',
            'title' => '検索',
            'description' => '検索の動きと、検索画面に出すもの。検索画面に出す項目と並び順は設定画面 (Web) で変えてください。',
            'items' => [
                ['key' => 'max_filesize', 'type' => 'number', 'label' => '検索結果に出す最大のファイルサイズ (MB)',
                    'help' => '0 で無制限。', 'min' => 0, 'max' => 1000000, 'default' => 800],
                ['key' => 'usenfrequset', 'type' => 'bool', 'label' => '見つからなかった曲リスト',
                    'labels' => ['使用する', '使用しない'], 'default' => false],
                ['key' => 'listerdb_index_default_collapsed', 'type' => 'bool',
                    'label' => 'りすたーDB検索の索引を最初は閉じておく',
                    'labels' => ['閉じる', '開く'], 'default' => false],
                ['key' => 'online_preview', 'type' => 'bool', 'label' => 'オンラインからの動画プレビュー',
                    'help' => 'インターネット経由でつないだときも、検索結果の動画プレビューを使えるようにします。',
                    'labels' => ['使用する', '使用しない'], 'default' => false],
                ['key' => 'historylog', 'type' => 'bool', 'label' => '検索ログの保存',
                    'labels' => ['保存する', '保存しない'], 'default' => false],
                ['key' => 'anisoninfomanynumber', 'type' => 'number', 'label' => 'anison.info 詳細検索の表示件数',
                    'help' => '検索結果がこの数を超えたとき、作品名や歌手名と一緒に結果を出します。0 で 1 件でもあれば出します。',
                    'min' => 0, 'max' => 10000, 'default' => 15],
                ['key' => 'use_setlist_cool', 'type' => 'bool', 'section' => 'クール一覧',
                    'label' => 'クール一覧タブ',
                    'help' => '検索・予約のタブに「クール一覧」(公開 viewer のクール集計・ランキング) を出します。',
                    'labels' => ['使用する', '使用しない'], 'default' => false],
                ['key' => 'setlist_search_backend', 'type' => 'choice', 'section' => 'クール一覧',
                    'label' => 'クール一覧から開く検索先',
                    'choices' => ['listerdb' => 'ゆかりすたー', 'everything' => 'Everything'], 'default' => 'listerdb'],
                ['key' => 'setlist_stats_url', 'type' => 'text', 'section' => 'クール一覧',
                    'label' => '集計データの取得元 URL (viewer.html)',
                    'default' => 'https://hachi515.github.io/karaoke_setlist/viewer.html'],
            ],
        ],
        [
            'id' => 'player',
            'title' => '再生',
            'description' => '動作モード・プレーヤー・音量・配信・BGV。プレーヤーのパスや実行コマンドは「PC の設定」で。',
            'items' => [
                ['key' => 'playmode', 'type' => 'choice', 'label' => '動作モード',
                    'choices' => [
                        '1' => '自動再生開始モード',
                        '2' => '手動再生開始モード',
                        '3' => '手動プレイリスト登録モード',
                        '4' => 'BGM モード (ジュークボックス)',
                        '5' => 'BGM モード (フルランダム)',
                    ], 'default' => '3'],
                ['key' => 'autoplay_show', 'type' => 'bool', 'label' => '自動再生の操作を一般の人にも出す',
                    'help' => 'プレイヤーコントローラー画面に自動再生の操作を出します。',
                    'labels' => ['有効', '無効'], 'default' => false],
                ['key' => 'xamppautorestart', 'type' => 'bool', 'label' => 'xampp の自動再起動',
                    'help' => 'ブラウザのボタンから自動再生を起動できない環境では「使用しない」にしてください。',
                    'labels' => ['使用する', '使用しない'], 'default' => true],
                ['key' => 'moviefullscreen', 'type' => 'bool', 'section' => 'MPC', 'label' => 'MPC のフルスクリーンボタン',
                    'labels' => ['有効', '無効'], 'default' => false],
                ['key' => 'startvolume50', 'type' => 'bool', 'section' => 'MPC', 'label' => '再生を始めるときに音量を戻す',
                    'help' => 'MPC で動画の再生を始めるとき、下の音量に戻します。',
                    'labels' => ['有効', '無効'], 'default' => true],
                ['key' => 'startvolume', 'type' => 'range', 'section' => 'MPC', 'label' => '戻す音量 (%)',
                    'min' => 0, 'max' => 100, 'step' => 1, 'default' => 50],
                ['key' => 'usekeychange', 'type' => 'bool', 'section' => 'MPC', 'label' => 'キーチェンジ',
                    'help' => 'プレーヤー画面にキー変更ボタンを出します (簡易キーチェンジャーの準備が要ります)。',
                    'labels' => ['使用する', '使用しない'], 'default' => false],
                ['key' => 'waitplayercheckstart', 'type' => 'number', 'section' => 'MPC',
                    'label' => 'プレーヤーの動作監視を始めるまでの待ち時間 (秒)',
                    'min' => 0, 'max' => 600, 'default' => 2],
                ['key' => 'playerchecktimes', 'type' => 'number', 'section' => 'MPC',
                    'label' => 'プレーヤーの動作監視のチェック回数',
                    'min' => 0, 'max' => 100, 'default' => 3],
                ['key' => 'usevideocapture', 'type' => 'choice', 'section' => '配信',
                    'label' => '配信曲にビデオキャプチャデバイスを使う',
                    'help' => '「別のアプリを使用する」のときのアプリは「PC の設定」で。',
                    'choices' => ['2' => '使用しない', '1' => 'MPC-BE を使用する', '3' => '別のアプリを使用する'],
                    'default' => '2'],
                ['key' => 'toggled3dfullscreen', 'type' => 'bool', 'section' => '配信',
                    'label' => 'キャプチャ使用時に Direct3D フルスクリーンを切り替える',
                    'help' => '普段の再生で Direct3D フルスクリーンを有効にしているときに有効にします。',
                    'labels' => ['有効', '無効'], 'default' => false],
                ['key' => 'usebgv', 'type' => 'bool', 'section' => 'BGV',
                    'label' => 'BGV モード',
                    'help' => 'BGV のフォルダは「PC の設定」で。フォルダが空なら BGV の検索画面は出ません。',
                    'labels' => ['使用する', '使用しない'], 'default' => false],
            ],
        ],
        [
            'id' => 'look',
            'title' => '見た目 (Web 版)',
            'description' => 'Web 版の色・外観プリセット・背景画像の見え方。背景画像の登録は設定画面 (Web) で。',
            'items' => [
                ['key' => 'bgcolor', 'type' => 'color', 'label' => 'ページの背景色', 'default' => '#F8ECE0'],
                ['key' => 'ui_skin_preset', 'type' => 'choice', 'label' => '外観プリセット',
                    'help' => 'カードの形・影・枠線・アクセント色をまとめて切り替えます。背景画像・背景色・透過度の設定はそのまま使えます。',
                    'choices' => $skin_choices, 'default' => 'default'],
                ['key' => 'ui_skin_card_opacity', 'type' => 'range', 'label' => 'プリセット面の透過度 (%)',
                    'help' => 'プリセットが加えるカード面・ヘッダー面の見え方だけを変えます。',
                    'min' => 0, 'max' => 100, 'step' => 1, 'default' => 100],
                ['key' => 'bg_image_mode', 'type' => 'choice', 'section' => '背景画像', 'label' => '背景画像の並べ方',
                    'help' => 'タイル状では画像を切り抜かず、そのまま繰り返して敷き詰めます。',
                    'choices' => ['cover' => '画面全体に拡大', 'tile' => 'タイル状に並べる'], 'default' => 'cover'],
                ['key' => 'bg_tile_size', 'type' => 'range', 'section' => '背景画像', 'label' => 'タイルの大きさ (px)',
                    'help' => 'タイル 1 枚の表示幅。0 で画像の原寸で並べます。', 'min' => 0, 'max' => 600, 'step' => 10,
                    'default' => 200],
                ['key' => 'bg_card_opacity', 'type' => 'range', 'section' => '背景画像', 'label' => 'カードの透過度 (%)',
                    'help' => '低くするほどカード (各パネル) が透けて背景画像が見えます。', 'min' => 0, 'max' => 100,
                    'step' => 1, 'default' => 100],
                ['key' => 'bg_overlay_opacity', 'type' => 'range', 'section' => '背景画像',
                    'label' => '背景オーバーレイの透過度 (%)',
                    'help' => '背景画像の上にページの背景色をかぶせる強さ。100% で背景色だけ (画像は見えない)、0% で画像がそのまま見えます。',
                    'min' => 0, 'max' => 100, 'step' => 1, 'default' => 100],
            ],
        ],
        [
            'id' => 'access',
            'title' => '接続と連携',
            'description' => 'パスワード・インターネット接続・コメントサーバー・ビンゴ・Google 同期。',
            'items' => [
                ['key' => 'configpass', 'type' => 'secret', 'section' => 'パスワード', 'label' => '設定画面パスワード',
                    'help' => '管理者設定と Web の設定画面に入るときのパスワードです。半角の英数字と . _ - が使えます。'
                        . '消すと、だれでも設定を変えられるようになります。'
                        . '変えると、この端末に保存したパスワードも新しいものに合わせます。',
                    'chars' => 'word', 'max_length' => 64, 'role' => 'admin_password'],
                ['key' => 'useeasyauth', 'type' => 'bool', 'section' => 'パスワード', 'label' => '簡易認証',
                    'help' => '有効にすると、部屋につなぐときに下のキーワードが要ります。',
                    'labels' => ['使用する', '使用しない'], 'default' => false],
                ['key' => 'useeasyauth_word', 'type' => 'secret', 'section' => 'パスワード', 'label' => '簡易認証キーワード',
                    'help' => '半角の英数字と . _ - が使えます。消すと、簡易認証を使用していてもキーワードなしでつなげます。'
                        . '変えると、この端末の接続設定も新しいキーワードに合わせます。'
                        . 'ほかの人は、新しいキーワードでつなぎ直す必要があります。',
                    'chars' => 'word', 'max_length' => 64, 'role' => 'easyauth_word'],
                ['key' => 'connectinternet', 'type' => 'bool', 'section' => '接続', 'label' => 'インターネット接続',
                    'help' => '「使用しない」にすると、インターネット接続が前提の機能を無効にします。',
                    'labels' => ['使用する', '使用しない'], 'default' => true],
                ['key' => 'commenturl_base', 'type' => 'choice', 'section' => 'コメントサーバー',
                    'label' => 'コメントサーバー',
                    'choices' => [
                        'notset' => '使用しない',
                        'http://localhost/cms/r.php' => 'ローカル (http://localhost/cms/r.php)',
                        'http://xsd.php.xdomain.jp/r2.php' => 'リモート (http://xsd.php.xdomain.jp/r2.php)',
                    ], 'default' => 'http://localhost/cms/r.php'],
                ['key' => 'commentroom', 'type' => 'text', 'section' => 'コメントサーバー',
                    'label' => 'コメントのルーム名 (半角英数字 8 文字まで)', 'default' => '1000'],
                ['key' => 'helpurl', 'type' => 'text', 'section' => 'そのほか', 'label' => 'ヘルプの URL',
                    'help' => '使わないときは空欄。', 'default' => ''],
                ['key' => 'usebingo', 'type' => 'bool', 'section' => 'そのほか', 'label' => 'ビンゴ表示機能',
                    'labels' => ['使用する', '使用しない'], 'default' => false],
                ['key' => 'google_client_id', 'type' => 'text', 'section' => 'Google 同期', 'label' => 'Google Client ID',
                    'help' => 'マイページのデータを Google Drive に保存して、複数のサーバーで共有する機能の設定です。',
                    'placeholder' => '123456789-xxxx.apps.googleusercontent.com',
                    'read' => 'admin_settings_read_google'],
                ['key' => 'google_client_secret', 'type' => 'secret', 'section' => 'Google 同期',
                    'label' => 'Google Client Secret',
                    'help' => '中継サーバー側に設定しているときは空のままにします。',
                    'chars' => 'ascii', 'max_length' => 512],
                ['key' => 'google_relay_url', 'type' => 'text', 'section' => 'Google 同期', 'label' => '中継サーバーの URL',
                    'placeholder' => 'https://ykr.moe/mypage_google_callback.php',
                    'read' => 'admin_settings_read_google'],
                ['key' => 'google_relay_secret', 'type' => 'secret', 'section' => 'Google 同期',
                    'label' => '中継シークレット',
                    'help' => '中継サーバーとこのサーバーで共有する秘密の鍵です。中継サーバーの管理者から受け取ってください。',
                    'chars' => 'ascii', 'max_length' => 512],
            ],
        ],
        [
            'id' => 'pc',
            'title' => 'PC の設定 (詳細)',
            'description' => 'サーバー PC のファイルの場所や、PC で実行するコマンド。間違えると再生や検索ができなくなるので、'
                . 'PC の状態が分かっているときだけ変えてください。',
            'items' => [
                ['key' => 'playerpath_select', 'type' => 'choice', 'section' => 'プレーヤー',
                    'label' => 'MPC-BE の場所',
                    'choices' => [
                        'C:\\Program Files\\MPC-BE\\mpc-be64.exe' => 'C:\\Program Files\\MPC-BE\\mpc-be64.exe (64bit 版の標準)',
                        'C:\\Program Files (x86)\\MPC-BE\\mpc-be.exe' => 'C:\\Program Files (x86)\\MPC-BE\\mpc-be.exe (64bit OS で 32bit 版)',
                        'C:\\Program Files\\MPC-BE\\mpc-be.exe' => 'C:\\Program Files\\MPC-BE\\mpc-be.exe (32bit OS で 32bit 版)',
                        'C:\\Program Files\\MPC-BE x64\\mpc-be64.exe' => 'C:\\Program Files\\MPC-BE x64\\mpc-be64.exe (64bit OS で 64bit 版)',
                        'その他PATH指定' => 'その他 (下の欄で指定)',
                    ], 'default' => 'C:\\Program Files\\MPC-BE\\mpc-be64.exe'],
                ['key' => 'playerpath_any', 'type' => 'path', 'section' => 'プレーヤー',
                    'label' => 'MPC-BE の場所 (その他)',
                    'help' => '上で「その他」を選んだときに使います。', 'default' => ''],
                ['key' => 'foobarpath', 'type' => 'path', 'section' => 'プレーヤー', 'label' => 'foobar2000 の場所',
                    'default' => '.\\foobar2000\\foobar2000.exe'],
                ['key' => 'otherplayer_path', 'type' => 'path', 'section' => 'プレーヤー', 'label' => '別プレーヤーの場所',
                    'help' => '「<コマンド> <ファイル名>」で起動します。空欄なら手動で再生します。', 'default' => ''],
                ['key' => 'autoplay_exec', 'type' => 'command', 'section' => '自動再生',
                    'label' => '自動再生プログラム',
                    'help' => '例: autoplaystart_mpc_xampp.bat (xampp 環境)', 'default' => 'autoplaystart_mpc_xampp.bat'],
                ['key' => 'captureapli_path', 'type' => 'path', 'section' => '配信',
                    'label' => '配信表示アプリの場所',
                    'help' => '「配信曲にビデオキャプチャデバイスを使う」が「別のアプリを使用する」のときに使います。',
                    'default' => ''],
                ['key' => 'DeliveryCMD', 'type' => 'command', 'section' => '配信', 'label' => '配信開始時に実行するコマンド',
                    'default' => ''],
                ['key' => 'DeliveryCMDEND', 'type' => 'command', 'section' => '配信', 'label' => '配信終了時に実行するコマンド',
                    'default' => ''],
                ['key' => 'BGVfolder', 'type' => 'path', 'section' => 'BGV', 'label' => 'BGV のフォルダ',
                    'help' => '空欄なら BGV の検索画面は出ません。', 'default' => ''],
                ['key' => 'BGVCMDSTART', 'type' => 'command', 'section' => 'BGV', 'label' => 'BGV 開始時に実行するコマンド',
                    'default' => ''],
                ['key' => 'BGVCMDEND', 'type' => 'command', 'section' => 'BGV', 'label' => 'BGV 終了時に実行するコマンド',
                    'default' => ''],
                ['key' => 'listerDBPATH', 'type' => 'path', 'section' => '検索', 'label' => 'りすたーDB の場所',
                    'default' => 'list\\List.sqlite3'],
                ['key' => 'dbname', 'type' => 'text', 'section' => 'リクエストリスト', 'label' => 'DB ファイル名',
                    'help' => '変えると別のリクエストリスト (DB) に切り替わります。例: request_20261224.db',
                    'default' => 'request.db'],
            ],
        ],
    ];
}
