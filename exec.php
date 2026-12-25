<?php
$db = null;

require_once 'commonfunc.php';
//var_dump($_REQUEST);
$l_filename=$_REQUEST['filename'];
$l_singer=$_REQUEST['singer'];
$l_freesinger=$_REQUEST['freesinger'];
$l_comment=$_REQUEST['comment'];
$l_kind=$_REQUEST['kind'];
$l_fullpath= "";
if(array_key_exists("fullpath", $_REQUEST)) {
    $l_fullpath = $_REQUEST["fullpath"];
}
$l_secret = 0;
if(array_key_exists("secret", $_REQUEST)) {
    $l_secret = $_REQUEST["secret"];
}
$l_urlreq = 0;
if( mb_stristr($l_kind , "URL指定") !== FALSE ){
    $l_urlreq = 1;
}
$l_loop = 0;
if(array_key_exists("loop", $_REQUEST)) {
    $l_loop = $_REQUEST["loop"];
    $l_kind="カラオケ配信";
}

$l_clientip = $_SERVER['REMOTE_ADDR'];
if(array_key_exists("clientip", $_REQUEST)) {
    $l_clientip = $_REQUEST["clientip"];
}

$l_clientua = $_SERVER['HTTP_USER_AGENT'];
if(array_key_exists("clientua", $_REQUEST)) {
    $l_clientua = $_REQUEST["clientua"];
}

$selectid = 'none';
if(array_key_exists("selectid", $_REQUEST)) {
    $selectid = $_REQUEST["selectid"];
    if(!is_numeric($selectid)){
        $selectid = 'none';
    }
}

if(array_key_exists("urlreq", $_REQUEST)) {
    $l_urlreq = $_REQUEST["urlreq"];
}

$l_otherplayer = 0;
if(array_key_exists("otherplayer", $_REQUEST)) {
    $l_otherplayer = $_REQUEST["otherplayer"];
    if($l_kind === '動画' ){
        $l_kind = '動画_別プ';
    }
}

$l_keychange = 0;
if(array_key_exists("keychange", $_REQUEST)) {
    $l_keychange = $_REQUEST["keychange"];
    if(!is_numeric($l_keychange)){
        $l_keychange = 0;
    }
}

$l_track = 0;
if(array_key_exists("track", $_REQUEST)) {
    $l_track = $_REQUEST["track"];
    if(!is_numeric($l_track)){
        $l_track = 0;
    }
}

$l_pause = 0;
if(array_key_exists("pause", $_REQUEST)) {
    $l_pause = $_REQUEST["pause"];
    if(!is_numeric($l_pause)){
        $l_pause = 0;
    }
}

$l_audiodelay = 0;
if(array_key_exists("audiodelay", $_REQUEST)) {
    $l_audiodelay = intval($_REQUEST["audiodelay"]);
    if($l_audiodelay < -9900 || $l_audiodelay > 9900){
        $l_audiodelay = 0;
    }
}

$l_volume = 0; // 0 = 変更なし（全体設定の戻す音量をそのまま使用）
if(array_key_exists("volume", $_REQUEST) && $_REQUEST["volume"] !== '') {
    $l_volume = intval($_REQUEST["volume"]);
    if($l_volume < -100 || $l_volume > 100){
        $l_volume = 0;
    }
}

$l_duration = 0;
if(array_key_exists("duration", $_REQUEST)) {
    $l_duration = intval($_REQUEST["duration"]);
    if($l_duration < 0) $l_duration = 0;
}


if(!empty($l_freesinger)){
$l_singer=$l_freesinger;
}

function getnewid($db){
    $sql = 'select count(*) from requesttable';
    $select = $db->query($sql);
    $count = $select->fetchColumn();
    $select->closeCursor();
    
    return $count + 1;
}

// 書式チェック
switch($l_kind) {
     case '動画':
     case 'カラオケ配信':
     case '小休止':
     case 'URL指定':
     case '動画_別プ':
         break;
     default:
         die();
}

if(mb_strlen($l_comment) > 512 ) die();
if(mb_strlen($l_filename) > 2048 ) die();
if(mb_strlen($l_singer) > 256 ) die();
if(mb_strlen($l_freesinger) > 256 ) die();

// 会の終わり (区切り) を超える予約は断る (管理画面で「超える予約を受け付けない」にしたとき)。
// 曲の長さが分からない予約 (duration=0: URL指定・小休止など) は判定せずに受け付ける。
// 応答ヘッダーを送るため、出力 (この PHP ブロックを閉じた後の改行) より前で判定する
// (注意: // のコメントの中に PHP の閉じタグを書くと、そこでブロックが閉じてしまう)
require_once 'function_session_end.php';
$session_end_reject = session_end_reject_reason($db, $config_ini, $l_duration,
    is_numeric($selectid) ? (int)$selectid : null);
if ($session_end_reject !== null) {
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH'])
        && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        // アプリ・Web の XHR 送信: 409 + {"error": 理由, "reason": "session_end"}
        http_response_code(409);
        header('Content-Type: application/json; charset=utf-8');
        print json_encode(['error' => $session_end_reject, 'reason' => 'session_end'],
            JSON_UNESCAPED_UNICODE);
    } else {
        http_response_code(409);
        print '<!DOCTYPE html><html><head><meta charset="utf-8"><title>予約できません</title></head><body>'
            . '<p>' . htmlspecialchars($session_end_reject, ENT_QUOTES, 'UTF-8') . '</p>'
            . '<a href="requestlist_top.php">リクエストページに戻る</a></body></html>';
    }
    die();
}


// print("{$l_singer} さんの {$l_filename} を追加する予定。<br>");
?>

<?php
if(mb_stristr($l_kind , "URL指定") !== FALSE  || $l_urlreq == 1 ){
//  $l_fullpath = $l_filename;
  $displayfilename = $l_filename;
}else {
  $displayfilename = makesongnamefromfilename($l_filename) ;
}
if(is_numeric($selectid)){

/*** 既存登録の差し替え処理 ***/
// print($displayfilename);

try {
    $stmt = $db->prepare("SELECT * FROM requesttable WHERE id = :selectid ORDER BY id DESC");
    $stmt->bindValue(':selectid', (int)$selectid, PDO::PARAM_INT);
    $stmt->execute();
    $request = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
} catch (PDOException $e) {
	echo 'Connection failed: ' . $e->getMessage();
}

if($request[0]['nowplaying'] === '再生中' || $request[0]['nowplaying'] === '再生開始待ち' ) {
   $new_nowplaying = '変更中';
}else{
   $new_nowplaying = $request[0]['nowplaying'];

}

try {
    $sql = "UPDATE requesttable set songfile=:fn, singer=:sing, comment=:comment, kind=:kind, fullpath=:fp, secret=:secret, loop=:loop, nowplaying=:nowplaying, keychange=:keychange, track=:track, pause=:pause, audiodelay=:audiodelay, duration=:duration, volume=:volume where id = :selectid";
    $stmt = $db->prepare($sql);
} catch (PDOException $e) {
	echo 'Connection failed: ' . $e->getMessage();
}
	if ($stmt === false ){
		print("UPDATE　 prepare 失敗しました。<br>");
	}

$arg = array(
	':fn' =>  $displayfilename,
	':sing' => $l_singer,
	':comment' => $l_comment,
	':kind' => $l_kind,
	':fp' => $l_fullpath,
	':secret' => $l_secret,
	':loop' => $l_loop,
	':nowplaying' => $new_nowplaying,
	':keychange' => $l_keychange,
	':track' => $l_track,
	':pause' => $l_pause,
	':audiodelay' => $l_audiodelay,
	':duration' => $l_duration,
	':volume' => $l_volume,
	':selectid' => (int)$selectid
	);
}else {
  try {
    $sql = "INSERT INTO requesttable (songfile, singer, comment, kind, fullpath, nowplaying, status, clientip, clientua, playtimes, secret, loop, keychange, track, pause, audiodelay, duration, volume) VALUES (:fn, :sing, :comment, :kind, :fp, :np, :status, :ip, :ua, 0 ,:secret,:loop, :keychange, :track, :pause, :audiodelay, :duration, :volume)";
    $stmt = $db->prepare($sql);
  } catch (PDOException $e) {
	echo 'Connection failed: ' . $e->getMessage();
  }
	if ($stmt === false ){
		print("INSERT　 prepare 失敗しました。<br>");
	}

  $arg = array(
	':fn' =>  $displayfilename,
	':sing' => $l_singer,
	':comment' => $l_comment,
	':kind' => $l_kind,
	':fp' => $l_fullpath,
	':np' => "未再生",
	':status' => 'new',
	':ip' => $l_clientip  ,
	':ua' => $l_clientua ,
	':secret' => $l_secret,
	':loop' => $l_loop,
	':keychange' => $l_keychange,
	':track' => $l_track,
	':pause' => $l_pause,
	':audiodelay' => $l_audiodelay,
	':duration' => $l_duration,
	':volume' => $l_volume
	);
}
if (is_numeric($selectid)) {
    // 差し替え: UPDATEのみ実行、reqorderは変更しない
    $newid = (int)$selectid;
    $ret = $stmt->execute($arg);
    if (!$ret) {
        print(htmlspecialchars((string)$l_filename, ENT_QUOTES, 'UTF-8') . " を追加にしっぱいしました。");
        die();
    }
} else {
    // 新規追加: BEGIN IMMEDIATEで同時アクセス競合を防ぎ、INSERT〜reqorder割り当て〜自動整列を一括処理
    // PDO::ERRMODE_EXCEPTION 設定により、BEGIN IMMEDIATE が SQLITE_BUSY で失敗した場合も
    // 例外が飛ぶため、try-catch でロールバックを確実に行う
    try {
        $db->exec("BEGIN IMMEDIATE;");
        $stmt->execute($arg);
        $newid = (int)$db->lastInsertId();
        // reqorder は「現在の最大値+1」とし、新規予約を末尾（最後に再生）に追加する
        $maxrow = $db->query(
            "SELECT COALESCE(MAX(reqorder), 0) AS maxreq FROM requesttable WHERE id != " . $newid
        )->fetch(PDO::FETCH_ASSOC);
        $newreqorder = (int)$maxrow['maxreq'] + 1;
        $stmt_u = $db->prepare('UPDATE requesttable SET reqorder = :reqorder, status = \'OK\' WHERE id = :id');
        $stmt_u->bindValue(':reqorder', $newreqorder, PDO::PARAM_INT);
        $stmt_u->bindValue(':id', $newid, PDO::PARAM_INT);
        $stmt_u->execute();
        if (!empty($DEBUG))
            print "reqorder set to {$newreqorder} for id={$newid}<br />";
        // request_automove は config.ini に無い場合があるため未定義 Warning を防ぐ
        // (Warning が XHR の JSON 応答 {"newid":N} に混入するのを避ける)
        if (($config_ini["request_automove"] ?? 0) == 1) {
            require_once('function_moveitem.php');
            $list = new MoveItem;
            $list->getturnlist($db);
            $newreq = $list->get_new_reqorder($newid);
            $list->insertreqorder($newid, $newreq);
            $list->save_allrequest($db);
        }
        $db->exec("COMMIT;");
    } catch (Exception $e) {
        $db->exec("ROLLBACK;");
        print(htmlspecialchars((string)$l_filename, ENT_QUOTES, 'UTF-8') . " を追加に失敗しました。しばらく待ってから再試行してください。");
        die();
    }

}

// 曲情報 (song_name / lister_*) の初期値を決めて保存する。
// - 予約の変更 (selectid) で、曲を選び直しておらず、予約に曲情報が入っている:
//   その値を引き継ぐ (「曲の情報を修正」で直した値や、空にした項目もそのまま)
// - 新規・曲の選び直し・曲情報がまだ入っていない予約: ListerDB から取得する。
//   変更で見つからない場合は、前の曲の情報が残らないよう空にする
// どちらの場合も、変更と同時に直した値はこのあと api/song_metadata.php で上書きされる
$songinfo_keys = ['song_name', 'lister_artist', 'lister_work', 'lister_op_ed', 'lister_comment'];
$lfd_row = false;
if (is_numeric($selectid)
    && (string)($request[0]['fullpath'] ?? '') === (string)$l_fullpath
    // パスの無い予約 (URL 指定・カラオケ配信など) は名前で同じ曲かを見分ける
    && (!empty($l_fullpath) || $request[0]['songfile'] === $displayfilename)) {
    $current = [];
    foreach ($songinfo_keys as $key) {
        $current[$key] = (string)($request[0][$key] ?? '');
    }
    if (implode('', $current) !== '') {
        $lfd_row = $current;
    }
}
if (!$lfd_row && !empty($l_fullpath) && array_key_exists('listerDBPATH', $config_ini)) {
    $lister_dbpath = urldecode($config_ini['listerDBPATH']);
    if (file_exists($lister_dbpath)) {
        require_once 'function_search_listerdb.php';
        $lfd_row = listerdb_lookup_songinfo($l_fullpath, $lister_dbpath);
    }
}
if (!$lfd_row && is_numeric($selectid)) {
    $lfd_row = array_fill_keys($songinfo_keys, '');
}
if ($lfd_row) {
    $db->exec(
        'UPDATE requesttable SET '
        . 'song_name='      . $db->quote($lfd_row['song_name'])      . ','
        . 'lister_artist='  . $db->quote($lfd_row['lister_artist'])  . ','
        . 'lister_work='    . $db->quote($lfd_row['lister_work'])    . ','
        . 'lister_op_ed='   . $db->quote($lfd_row['lister_op_ed'])   . ','
        . 'lister_comment=' . $db->quote($lfd_row['lister_comment'])
        . ' WHERE id=' . $newid
    );
}
notify_requestlist_update();

// 歌う人名をクッキーに保存（次回 request_confirm.php でIP+UAマッチングの代わりに使われる）
$nonameusername = urldecode($config_ini['nonameusername']);
if (!empty($l_singer) && $l_singer !== $nonameusername && $l_kind !== '小休止') {
    setcookie("YkariUsername", $l_singer, time() + 5184000, '/');
}

// マイページ: 新規追加時のみ選曲履歴に記録 (差し替えは記録しない)
if (!is_numeric($selectid) && configbool("usemypage", true)) {
    require_once 'mypage_class.php';
    $mypage = new MypageUser($db);
    $mypage->addHistory($l_fullpath, $displayfilename, $l_kind);
}

if(!empty($DEBUG)){
    print(htmlspecialchars((string)$l_filename, ENT_QUOTES, 'UTF-8') . " を追加しました。<br>");
    print("1秒後に登録ページに移動します<br>");
}

//print "きぬ";
if(isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest'){
   $newidnotice = '{"newid": '.$newid.'}';
   print $newidnotice;
}else {
   print<<<EOT
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<META http-equiv="refresh" content="1; url=requestlist_top.php?showid=$newid" />
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<title>DB登録中</title>
</head>
<body>
<pre >
EOT;
// var_dump( $_REQUEST);
   print<<<EOT
</pre>

<a href="requestlist_top.php" > リクエストページに戻る <a><br>
EOT;
    $sql = "SELECT * FROM requesttable ORDER BY id DESC";
    if(!empty($DEBUG)){
        print '現在の登録状況<br>';

        try{

            $select = $db->query($sql);

            while($row = $select->fetch(PDO::FETCH_ASSOC)){
	            echo implode("|", $row) . "\n<br>";
            }
            $db = null;

        }catch(PDOException $e) {
		    printf("Error: %s\n", $e->getMessage());
		    die();
        }
    }
    print<<<EOT
</body>
</html>
EOT;
}

?>
