<?php
//setlocale(LC_ALL,  'ja_JP.UTF-8','ja_JP.Shift_JIS');
if (setlocale(LC_ALL,  'ja_JP.UTF-8', 'Japanese_Japan.932') === false) {
    logtocmd('Locale not found: ja_JP.UTF-8');
    exit(1);
}

// 時間デバッグをする際はこちらをコピーする。
// echo "\n".date("H時i分s秒" )."function ".__LINE__;


date_default_timezone_set('Asia/Tokyo');
require_once 'commonfunc.php';
require_once 'mpcctrl_func.php';
require_once 'binngo_func.php';
//require_once("getid3/getid3.php");

if(empty($playerpath)){
    $MPCPATH='C:\Program Files (x86)\MPC-BE\mpc-be.exe';
}else{
    $MPCPATH=$playerpath;
}
$mpcpath_parts = pathinfo($MPCPATH);
//var_dump($mpcpath_parts);
//echo $ADDPATHCMD."\n";
$ORGPATH=getenv('PATH');
$ADDPATHCMD='PATH='.$ORGPATH.';'.$mpcpath_parts['dirname'];
//echo $ADDPATHCMD."\n";
putenv($ADDPATHCMD);
$playercommandname = basename($playerpath);
// logtocmd $playercommandname;
if(empty($foobarpath)){
    $FOOBARPATH='C:\Program Files (x86)\foobar2000\foobar2000.exe';
}else{
    $FOOBARPATH=$foobarpath;
}
$MPCSTATURL='http://localhost:13579/info.html';
$MPCBESTATURL='http://localhost:13579/status.html';
$MPCCMDURL='http://localhost:13579/command.html';
$MPCFILEOPENURL='http://localhost:13579/browser.html?path=';
$FOOBARSTATURL='http://localhost:82/karaokectrl/';
$MPCKEYCHANGEURL='http://localhost/mpcctrl.php?key=';

//★ phpファイルコール時にMPCを起動（※事前にMPCを最大化して終了しておくこと！）
$mpcpsflg = mpcpscheck();	//★
if(!$mpcpsflg){	//★
    $execcmd="$ADDPATHCMD & start  \"\" \"".$MPCPATH."\"" . " /fullscreen \" > NUL \n";	//★
//    $fp = popen($execcmd,'r');	//★
//    pclose($fp);	//★
    sleep(2);	//★
}	//★

function file_exist_check_japanese($filename){
/*
 $fileinfo=file_exists($filename);
 if($fileinfo != FALSE){
     return TRUE;
 }
*/
 $fileinfo = @fopen(addslashes($filename),'r');
 if($fileinfo != FALSE){
     fclose($fileinfo);
     // logtocmd 'DEBUG : Success fopen' ;
     return TRUE;
 }
 
 return FALSE;
}

// pfwd の起動・停止。pfwd_exec.php は管理者認証が必要なので、HTTP 経由ではなく直接操作する
function pfwd_control_direct($start){
   global $config_ini;
   if(!array_key_exists("pfwdplace",$config_ini) || empty($config_ini["pfwdplace"])) return;
   require_once 'pfwdctl.php';
   $pfwdinfo = new pfwd();
   $pfwdinfo->pfwdpath = urldecode($config_ini["pfwdplace"]);
   ob_start();
   $ok = $pfwdinfo->readpfwdcfg();
   ob_end_clean();
   if(!$ok) return;
   if($start){
       $pfwdinfo->startpfwdcmd();
   }else{
       $pfwdinfo->stoppfwdcmd();
   }
}

function workcheck_pfwd(){
   global $config_ini;
   $usepfwdcheck = false;
   
   if(array_key_exists("usepfwdcheck",$config_ini)) {
       $usepfwdcheck = $config_ini["usepfwdcheck"];
       if($usepfwdcheck != 1 ) return true;
   }
   
   
   /* disable check? */
   if(array_key_exists("onlinechecktimeout",$config_ini)) {
   }else {
     return true;
   }
   if($config_ini["onlinechecktimeout"] == 0 ) return true;
   /* 設定が2以下の場合2秒に設定する */
   if($config_ini["onlinechecktimeout"] < 2 ) $config_ini["onlinechecktimeout"] = 2;
   
   $checkresult = check_online_available($config_ini['globalhost'], $config_ini["onlinechecktimeout"]);
   if( $checkresult === "OK" ){
       return true;
   }
   if( $checkresult === "now disabled online") {
       return true;
   }

   $lpcnt = 2;
   while(true){
    logtocmd ('pfwdの通信断を検出。pfwdを再起動します:'.$checkresult) ;
    if($lpcnt > 10) 
     logtocmd ('おそらくネット接続先が変更になりました。再接続できるまでには時間がかかります:'.$lpcnt);
    logtocmd("pwfd stopping..");
    pfwd_control_direct(false);

    logtocmd( "wait". $lpcnt ."sec");
    sleep($lpcnt);

    logtocmd ("pwfd starting...");
    pfwd_control_direct(true);
    sleep(2);
     $checkresult = check_online_available($config_ini['globalhost'], $config_ini["onlinechecktimeout"]);
     if( $checkresult === "OK" ){
       break;
     }
     if( $checkresult === "now disabled online") {
       break;
     }
     $lpcnt+=8;
    if($lpcnt > 80){
     logtocmd ('ネット接続が切断されたままになっています。オフラインのまま継続します:'.$lpcnt);
     break;
    }
   }
    
}

function workcheck_andrestartxampp(){

    if( configbool("xamppautorestart", true) === false ){
        return;
    }

    $xamppstop_cmd = '..\xampp_stop.exe';
    $xamppstart_cmd = '.\start_xampp_fromphp.bat';
    $url = 'http://localhost/requestlist_table_json.php';
    
    $workedcheck = true;
    $stopstartsleeptime = 0;

    while($workedcheck){
    if( check_json_available_fromurl($url)){
       $workedcheck = false;
       // print 'xampp working'."\n";
    } else {
       if($stopstartsleeptime < 10 ){
           $stopstartsleeptime = $stopstartsleeptime + 1;
       }else{
           logtocmd('xamppに不具合発生中。自動再生を停止した後、xamppコントロールパネルでApacheのStop、Startしてみてください'."\n"); 
       }
       print 'apache happens some error'."\n";
       print 'now stopping xampp'."\n";
       exec($xamppstop_cmd);
       sleep($stopstartsleeptime);
       print getcwd();
       print 'now starting xampp'."\n";
       $cmd = 'start "" /I /MIN  '.$xamppstart_cmd.'';
       $fp = popen($cmd,'r');
       pclose($fp);
    }
    check_json_available_fromurl($url);
    }
}

function logtocmd($msg){
  if (!defined('PHP_VERSION_ID')) {
    $version = explode('.', PHP_VERSION);

    define('PHP_VERSION_ID', ($version[0] * 10000 + $version[1] * 100 + $version[2]));
  }
  
  if(PHP_VERSION_ID < 70100){
     $msg_out = mb_convert_encoding("$msg\n","SJIS-win");
  }else {
     $msg_out = "$msg\n";
  }

  print($msg_out);
}

function logtocmd_dbg($msg){
//  logtocmd($msg);
}

function mpcpscheck(){
   global $MPCCMDURL;
   global $playercommandname;
   $pscheck_cmd='tasklist /fi "imagename eq '.$playercommandname.'"';
   exec($pscheck_cmd, $psresult );
   sleep(1);
   $process_found = 0;
   
   foreach( $psresult as $psline ){
     $pos = strpos($psline,$playercommandname);
     if ( $pos !== FALSE) {
        $process_found = 1;
     }
   }
   return $process_found;

}

function mpcstop(){
   global $MPCCMDURL;
   global $playercommandname;
   $pscheck_cmd='tasklist /fi "imagename eq '.$playercommandname.'"';
   $pskill_cmd='TASKKILL /F /fi "imagename eq '.$playercommandname.'"';
   exec($pscheck_cmd, $psresult );
   sleep(1);
   
   $process_found = 0;
   
   foreach( $psresult as $psline ){
     $pos = strpos($psline,$playercommandname);
     if ( $pos !== FALSE) {
        $process_found = 1;
     }
   }
   
   if($process_found == 1){
       for($loopcount = 0 ; $loopcount < 2 ; $loopcount ++){
          $mpcstat = file_get_html_with_retry($MPCCMDURL."?wm_command=816", 10,0,4,500);
          if( $mpcstat === FALSE) {
              exec($pskill_cmd, $psresult );
              sleep(1);
              continue;
          }else{
              // finish check
              for($checkcount = 0 ; $checkcount < 10 ; $checkcount ++){
                  exec($pscheck_cmd, $psresult );
                  foreach( $psresult as $psline ){
                      $pos = strpos($psline,$playercommandname);
                      if ( $pos === FALSE) {
                          break;
                      }else {
                          exec($pskill_cmd, $psresult );
                          sleep(1);
                          continue;
                      }
                  }
              }
              break;
          }
       }
   }
}

function mpcrunningcheck($playerpath){

   global $MPCCMDURL;
   global $playercommandname;
   $pscheck_cmd='tasklist /fi "imagename eq '.$playercommandname.'"';
   //logtocmd $pscheck_cmd;
   exec($pscheck_cmd, $psresult );
   sleep(0.1);
   
   $process_found = FALSE;
   
   foreach( $psresult as $psline ){
     $pos = strpos($psline,$playercommandname);
     if ( $pos !== FALSE) {
        $process_found = TRUE;
        // logtocmd 'DEBUG: mpc is running';
     }
   }
   if(!$process_found)
   // logtocmd 'DEBUG: mpc is not running';
   return $process_found;
}

function startmpcandwait($playerpath,$waittime = 1){
   // start mpc
   global $MPCCMDURL;
   $execcmd="start  \"\" \"".$playerpath."\" > NUL \n";
   // logtocmd $execcmd;
   $fp = popen($execcmd,'r');
   //exec($execcmd);
   pclose($fp);
   // logtocmd 'DEBUG: now start mpc';
   sleep($waittime);
   
   // wait mpc web 
   // logtocmd 'DEBUG: now mpc first check start';
   file_get_html_with_retry($MPCCMDURL);
   // logtocmd 'DEBUG: now mpc first check end';
}

function mpc_waiting_start($db, $id){

// status を 再生開始待ちに
   $db->beginTransaction();
   $sql = "UPDATE requesttable set nowplaying = \"再生開始待ち\" WHERE id = $id ";
   $ret = $db->exec($sql);
   if (! $ret ) {
       logtocmd("再生開始待ち への変更にしっぱいしました。<br>");
   }
   // logtocmd("DEBUG:再生開始待ち への変更。$id<br>");
   $db->commit(); 
   notify_requestlist_update();
// status が 再生中になるのを待つ
   $state = 6;
   while($state == 6){
     $state = check_nowplaying_state ($db,$id);
     if($state != 6) break;
     sleep(0.5);
   }
   // logtocmd("DEBUG:再生中への変更確認。$id<br>");


}


function mpcplaylocalfile($playerpath,$playfilepath,$playmode, $db, $id, $waittime = 1){
     global $MPCCMDURL;
     global $MPCFILEOPENURL;


    if( $playmode == 2) {
            mpc_waiting_start($db, $id);
    }



    if(mpcrunningcheck($playerpath)===FALSE){
        startmpcandwait($playerpath,$waittime);
    }
   
   // wait mpc web 
   file_get_html_with_retry($MPCCMDURL);

    for($loopcount = 0 ; $loopcount < 1 ; $loopcount ++){
       
       $requesturl = $MPCFILEOPENURL.rawurlencode($playfilepath).'&redir=/info.html';
       // logtocmd $requesturl;
       $mpcstat = file_get_html_with_retry($requesturl, 1,2);
       
       if( $mpcstat === FALSE) {
           //var_dump($mpcstat);
           //sleep(0.1);
           continue;
       }else{
           break;
       }
    }

}

// Capture viewerソフトを終了させる
function captureviewstop(){
   global $config_ini;
   
   if(array_key_exists("captureapli_path", $config_ini)) {
     $capviewercommandname = basename_jp(urldecode($config_ini["captureapli_path"])); 

     if(!empty($capviewercommandname)){
       $pscheck_cmd='tasklist /fi "imagename eq '.$capviewercommandname.'"';
       exec($pscheck_cmd, $psresult );
       $process_found = 0;
       foreach( $psresult as $psline ){
         $pos = strpos($psline,$capviewercommandname);
         if ( $pos !== FALSE) {
            $process_found = 1;
         }
       }
       if($process_found == 1){
         //$pscheck_cmd='taskkill  /im '.$capviewercommandname.' -f';
         $pscheck_cmd='stopcapture.vbs '.$capviewercommandname;
         // logtocmd('DEBUG:'.$pscheck_cmd);
         exec($pscheck_cmd, $psresult );
         return true;
       }
     }
   }

   return false;
   
}

// Capture viewerソフトを起動する。(設定がなければMPCのデバイス再生)
function captureviewstart($playerpath,$waittime = 1){

  global $config_ini;
  if(array_key_exists("usevideocapture", $config_ini)) {
     if($config_ini["usevideocapture"]==3 ){
       if(array_key_exists("captureapli_path", $config_ini)) {
         if(!empty($config_ini["captureapli_path"])) {
           global $MPCCMDURL;
           mpcstop();
           $execcmd="start  \"\" \"".urldecode($config_ini["captureapli_path"])."\" > NUL \n";
           logtocmd ($execcmd);
           $fp = popen($execcmd,'r');
           //exec($execcmd);
           pclose($fp);
           // logtocmd 'DEBUG: now start capture_viewer';
           sleep(1);
           return true;
         }
       }
     }else if($config_ini["usevideocapture"]==1 ){
       $toggled3dfullscreen = false;
       if(array_key_exists("toggled3dfullscreen", $config_ini)) {
           if($config_ini["toggled3dfullscreen"] == 1){
               $toggled3dfullscreen = true;
           }
       }
       if($toggled3dfullscreen) {
           global $MPCCMDURL;
           $mpcstat = file_get_contents($MPCCMDURL."?wm_command=1023");
       }
       // MPCを一度終了させる。（終了させる必要がない場合は以下2行をコメントアウト）
       mpcstop();
       sleep(1);
       for($i = 0; $i < 10; $i++){
         if(mpcrunningcheck($playerpath)===FALSE){
          break;
         }
         mpcstop();
         sleep(1);
       }
       if($i >= 10 ){
           logtocmd ("captureviewstart: MPC Stop Failed");
       }
       mpcdevicestart($playerpath, $waittime);
       
       // ビデオキャプチャーデバイスでは、画面を画面いっぱいに引きのばす(GV-USB2では縦長になるので)
       $stretchvideo = true;
       if(array_key_exists("stretchvideo", $config_ini)) {
           if($config_ini["stretchvideo"] != 1){
               $stretchvideo = false;
           }
       }
       if($stretchvideo) {
           global $MPCCMDURL;
           $mpcstat = file_get_contents($MPCCMDURL."?wm_command=838");
       }

       return true;
     }
  }

  
  return false;
}

function mpcdevicestart($playerpath,$waittime = 1){
     global $MPCCMDURL;

    if(mpcrunningcheck($playerpath)===FALSE){
        startmpcandwait($playerpath,$waittime);
    }

    for($loopcount = 0 ; $loopcount < 2 ; $loopcount ++){
       $mpcstat = file_get_contents($MPCCMDURL."?wm_command=802", 5);
       
       if( $mpcstat === FALSE) {
           //var_dump($mpcstat);
           sleep(1);
           continue;
       }else{
           break;
       }
    }
}

function mpc_keychange($changekey){
    global $MPCKEYCHANGEURL;
    global $config_ini;
    
    if(is_null($changekey)) return;
    if($changekey == 0) return;
    if($config_ini['usekeychange'] != 1){
     file_get_html_with_retry('http://localhost/mpcctrl.php');
     return;
    }
    $mpccmd = $MPCKEYCHANGEURL.$changekey;
    file_get_html_with_retry($mpccmd,20,0,4,500);
}

function mpc_trackchange($changetrack){
    global $MPCCMDURL;
    global $config_ini;

    if(is_null($changetrack)) return;
    if(!is_numeric ($changetrack)) return;
    $mpccmd = $MPCCMDURL."?wm_command=952";
    $changecount=0;//★
    while($changecount<$changetrack){	//★
        file_get_contents($mpccmd);
        ++$changecount;	//★
    }
}

function startfoobarandwait($arg1,$waittime = 1){
   // start mpc
   global $FOOBARSTATURL;
   global $FOOBARPATH;
   $execcmd="start  \"\" \"".$FOOBARPATH."\" \"".$arg1."\" > NUL \n";
   // logtocmd $execcmd;
   $fp = popen($execcmd,'r');
   //exec($execcmd);
   pclose($fp);
   // logtocmd 'DEBUG: now start mpc';
   sleep($waittime);
   
   // wait mpc web 
   // logtocmd 'DEBUG: now mpc first check start';
   file_get_html_with_retry($FOOBARSTATURL);
   // logtocmd 'DEBUG: now mpc first check end';
}

function runningcheck_shop_karaoke($db,$id){

   $exit = 1;
   while($exit == 1)
   {
       // db statusを確認
       $stat = check_nowplaying_state ($db,$id);
       if($stat === 3  || $stat === 4 || $stat === 5){
           logtocmd (date("H.i.s")."Status is change to ".$stat." at id: ".$id."\n");
           $exit = 0;
           break;
       }
       //logtocmd "DEBUG: Endtime: " . date("H.i.s", $endtime) . ", Now: ".date("H.i.s", time());
       workcheck_pfwd();
       workcheck_andrestartxampp();
       sleep(2);
   }
}

function runningcheck_audio($db,$id,$playerchecktimes){

   $exit = 1;
   while($exit == 1)
   {
       // db statusを確認
       $stat = check_nowplaying_state ($db,$id);
       if($stat === 3 ){
           $exit = 0;
           break;
       }
       
       global $FOOBARSTATURL;
       $playerstat = file_get_html_with_retry($FOOBARSTATURL, (5 * $playerchecktimes ));
       if( $playerstat === FALSE) {
           logtocmd("maybe stop player\n");
           break;
       }
       //logtocmd $playerstat;
       $statusarray = json_decode(mb_convert_encoding($playerstat,"UTF-8"),true,4096);
       if( $statusarray === null ){
        logtocmd (json_last_error_msg());
        break;
       }
       // var_dump($statusarray);
       
       
       if($statusarray["IS_PLAYING"] == 0 && $statusarray["IS_PAUSED"] == 0 ){
           //finish playing
           //logtocmd "DEBUG: ".$statusarray["IS_PLAYING"]. ' '. $statusarray["IS_PAUSED"] . "\n";
           break;
           
       }
       if($statusarray["ITEM_PLAYING_POS"] >= ( $statusarray["ITEM_PLAYING_LEN"] - 2 )){
           //finish playing
           //logtocmd "DEBUG: ".$statusarray["ITEM_PLAYING_POS"]. '/'. $statusarray["ITEM_PLAYING_LEN"] . "\n";
           break;
       }
       workcheck_pfwd();
       workcheck_andrestartxampp();

       sleep(2);
   }
}

function minimum_playtimescheck_withoutme($all, $myid)
{
    $m_value = 4096; // max value of playtimes
    for($i=0; $i<count($all); $i++) {
        if($all[$i]['id'] == $myid){
             $mycount = $all[$i]['playtimes'];
        }
    }
    for($i=0; $i<count($all); $i++) {
        if($all[$i]['playtimes'] == $mycount )
            continue;
        $m_value = min($all[$i]['playtimes'], $m_value);
        //logtocmd "debug : $m_value ". '=min' . $all[$i]['playtimes'] . ':' . $m_value . "\n";
    }
    if($m_value >= 4096) {
        $m_value = $mycount + 1;
    }
    // logtocmd $m_value;
    return $m_value;
}


/**
 * @fn
 * check_filetype
 * @brief 指定したIDのファイルタイプを返す
 * @param ($db) DB
 * @param ($id) ID
 * @return 1: movie, 2 : audio, 3, URL, false :error
 */
function check_filetype ($db,$id){

        $sql = "SELECT songfile,fullpath,kind FROM requesttable  WHERE id = $id ORDER BY reqorder ASC ";
        $select = $db->query($sql);
        $rowall = $select->fetchAll(PDO::FETCH_ASSOC);
        $select->closeCursor();
        
        if($rowall === false) {
            logtocmd ("ERROR : Filename of $id is none");
            return false;
        }
        if( mb_stristr($rowall[0]['kind'], 'URL指定') !== FALSE ){
            return 3;
        }
        
        if( is_url($rowall[0]['songfile']) ){
            return 3;
        }

        if( is_url($rowall[0]['fullpath']) ){
            return 3;
        }
        
        $filepath = $rowall[0]['fullpath'];

        $extension = pathinfo($filepath, PATHINFO_EXTENSION);
        if( empty($extension) ){
            logtocmd ("ERROR : File of $id has no extension : $filepath");
            return false;
        // Audio File
        }elseif( strcasecmp($extension,"mp3") == 0 ){
            return 2;
        }elseif(strcasecmp($extension,"m4a") == 0 ){
            return 2;
        }elseif(strcasecmp($extension,"wav") == 0 ){
            return 2;
        }elseif(strcasecmp($extension,"ogg") == 0 ){
            return 2;
        }elseif(strcasecmp($extension,"flac") == 0 ){
            return 2;
        }elseif(strcasecmp($extension,"wma") == 0 ){
            return 2;
        }elseif(strcasecmp($extension,"aac") == 0 ){
            return 2;
        // Movie File
        }elseif(strcasecmp($extension,"mp4") == 0 ){
            return 1;
        }elseif(strcasecmp($extension,"avi") == 0 ){
            return 1;
        }elseif(strcasecmp($extension,"mkv") == 0 ){
            return 1;
        }elseif(strcasecmp($extension,"mpg") == 0 ){
            return 1;
        }elseif(strcasecmp($extension,"flv") == 0 ){
            return 1;
        }elseif(strcasecmp($extension,"webm") == 0 ){
            return 1;
        }elseif(strcasecmp($extension,"wmv") == 0 ){
            return 1;
        }elseif(strcasecmp($extension,"ogm") == 0 ){
            return 1;
        }elseif(strcasecmp($extension,"mov") == 0 ){
            return 1;
        }else{
        // unknown file set to movie
            return 1;
        }
}


/**
 * @fn
 * check_nowplaying_state
 * @brief 
 * @param ($db) DB
 * @param ($id) ID
 * @return 
 * 1:未再生, 
 * 2:再生中, 
 * 3:停止中, 
 * 4:再生済, 
 * 5:再生済？, 
 * 6:再生開始待ち, 
 * 7:変更中, 
 * その他：設定されている文字列
 */
function check_nowplaying_state ($db,$id){
    $sql = "SELECT nowplaying FROM requesttable  WHERE id = $id ORDER BY reqorder ASC ";
    $select = $db->query($sql);
    if($select === false){
        logtocmd ("ERROR : nowplaying of $id is none");
        return false;
    }
    $currentstatus = $select->fetchAll(PDO::FETCH_ASSOC);
    $select->closeCursor();
    
    if($currentstatus === false) {
        logtocmd ("ERROR : nowplaying of $id is none");
        return false;
    }
    
    // 項目が削除された際の処理
    if(count($currentstatus) < 1){
        logtocmd ("ERROR :  $id の項目は削除されました");
        return false;
    }
    $c_status = $currentstatus[0]['nowplaying'];
    
    if($c_status === '未再生'){
        return 1;
    }else if($c_status === '再生中'){
        return 2;
    }else if($c_status === '停止中'){
        return 3;
    }else if($c_status === '再生済'){
        return 4;
    }else if($c_status === '再生済？'){
        return 5;
        
    }else if($c_status === '再生開始待ち'){
        return 6;
    }else if($c_status === '変更中'){
        return 7;
    }else{
        return $c_status;
    }
        
}

function song_start_again($db,$id){

    $kind = check_filetype ($db,$id);
    if( $kind === 1 || $kind === 3 ){
        // case mpc
        global $MPCCMDURL;
        $requesturl=$MPCCMDURL.'?wm_command=-1&percent=0';
        $res = file_get_html_with_retry($requesturl);
        sleep(0.5);
        $requesturl=$MPCCMDURL.'?wm_command=887';
        $res = file_get_html_with_retry($requesturl);
    }else if( $kind === 2) {
        // case foobar
        global $FOOBARSTATURL;
        $requesturl=$MPCCMDURL.'?cmd=SeekSecond&param1=0';
        $res = file_get_html_with_retry($requesturl);
    }else {
//        break;
    }
}

function song_stop($kind, $stat = 'none'){
    global $MPCCMDURL;
    global $FOOBARSTATURL;
    global $config_ini;
    if( $kind === 1 || $kind === 3){
        // case mpc
        
        if($stat == 3)
        {  //★
          $volume = volume_fadeout();
          readconfig($dbname,$playmode,$playerpath,$foobarpath,$requestcomment,$usenfrequset,$historylog,$waitplayercheckstart,$playerchecktimes,$connectinternet,$usevideocapture,$moviefullscreen,$helpurl,$commenturl_base,$commentroot,$commenturl);  //★
          commentpost_v4("rqlst", "1", $commenturl);  //★
        }  //★
        
        $requesturl=$MPCCMDURL.'?wm_command=888';
        $res = file_get_html_with_retry($requesturl);
        
        if($stat == 3){
          set_volume($volume);
          file_get_html_with_retry('http://localhost/mpcctrl.php?cmd=start_first'); //★ 先頭へ巻き戻す
        }
    }else if( $kind === 2) {
        // case foobar
        $requesturl=$FOOBARSTATURL.'?cmd=PlayOrPause&param1=0';
        $res = file_get_html_with_retry($requesturl);
    }else {
//        break;
    }
}

/**
 * @fn
 * check_request_loop
 * @brief 
 * @param ($db) DB
 * @param ($id) ID
 * @return 1:Set loop, other:not set loop
 */

function check_request_loop($db,$id){
    $sql = "SELECT loop, pause FROM requesttable  WHERE id = $id ORDER BY reqorder ASC ";
    $select = $db->query($sql);
    if($select === false) return false;
    $currentstatus = $select->fetchAll(PDO::FETCH_ASSOC);
    $select->closeCursor();
    
    if($currentstatus === false) {
        logtocmd ("ERROR : nowplaying of $id is none");
        return false;
    }
    $c_status = $currentstatus[0]['loop'];
    if($currentstatus[0]['pause']){
        $c_status = $c_status + 2 ;
    }
    return $c_status;
    
}

function onerequestinfo_fromid($db,$id){
    $sql = "SELECT * FROM requesttable  WHERE id = $id ORDER BY reqorder ASC ";
    $select = $db->query($sql);
    if($select === false) return false;
    $currentrequest = $select->fetchAll(PDO::FETCH_ASSOC);
    $select->closeCursor();
    
    if($currentrequest === false) {
        logtocmd ("ERROR : nowplaying of $id is none");
        return false;
    }
    return $currentrequest[0];
}


//★ ファイル名チェックログ出力なし関数追加
function get_fullfilename2_local($l_fullpath,$word,&$filepath_utf8){
    $filepath_utf8 = "";
    // 引数チェック
    if(empty($l_fullpath) && empty($word) ) return "";
    // ファイル名のチェック
    // logtocmd ("Debug l_fullpath: $l_fullpath\r\n");
    global $config_ini;
    $lister_dbpath='';
    if (file_exist_check_japanese_cf(urldecode($config_ini['listerDBPATH'])) ){
        $lister_dbpath=urldecode($config_ini['listerDBPATH']);
    }
    $winfillpath = mb_convert_encoding($l_fullpath,"SJIS-win");
    $fileinfo=file_exist_check_japanese_cf($winfillpath);
    // logtocmd ("Debug#".$fileinfo);
    if($fileinfo !== FALSE){
        $filepath = $winfillpath;
        $filepath_utf8=$l_fullpath;
    }else{
      $filepath = null;
      // まず フルパス中のbasenameで再検索
      $songbasename = basename($l_fullpath);
      // ニコカラりすたーで検索
      if(!empty($lister_dbpath) ){
         //logtocmd ("fullpass file $l_fullpath is not found. Search from NicokaraLister DB.: $songbasename\r\n");
         require_once('function_search_listerdb.php');
         // DB初期化
         $lister = new ListerDB();
         $lister->listerdbfile = $lister_dbpath;
         $listerdb = $lister->initdb();
         if( $listerdb ) {
              $select_where = ' WHERE found_path LIKE ' . $listerdb->quote('%'.$songbasename.'%');
              $sql = 'select * from t_found '. $select_where.';';
              $alldbdata = $lister->select($sql);
              if($alldbdata){
                  $filepath_utf8 = $alldbdata[0]['found_path'];
                  $filepath = mb_convert_encoding($filepath_utf8,"cp932","UTF-8");
                  //logtocmd ($songbasename.'代わりに「'.$filepath_utf8.'」を再生します'."\n");
                  return $filepath;
              }
              // 曲名で再検索
              $select_where = ' WHERE found_path LIKE ' . $listerdb->quote('%'.$word.'%');
              $sql = 'select * from t_found '. $select_where.';';
              $alldbdata = $lister->select($sql);
              if($alldbdata){
                  $filepath_utf8 = $alldbdata[0]['found_path'];
                  $filepath = mb_convert_encoding($filepath_utf8,"cp932","UTF-8");
                  logtocmd ($word.'代わりに「'.$filepath_utf8.'」を再生します'."\n");
                  return $filepath;
              }
              
         }         
         
      }
      // Everythingで検索
      // logtocmd ("fullpass file $winfillpath is not found. Search from Everything DB.: $songbasename\r\n");
      $jsonurl = "http://" . "localhost" . ":81/?search=" . urlencode($songbasename) . "&sort=size&ascending=0&path=1&path_column=3&size_column=4&json=1";
      $json = file_get_html_with_retry($jsonurl, 5);
      if($json != false){
          $decode = json_decode($json, true);
          if($decode != NULL && isset($decode['results']['0'])){
            if(array_key_exists('path',$decode['results']['0']) && array_key_exists('name',$decode['results']['0'])){
                $filepath_utf8 = $decode['results']['0']['path'] . "\\" . $decode['results']['0']['name'];
                $filepath = mb_convert_encoding($filepath_utf8,"cp932","UTF-8");
            }
          }
      }
      if(empty($filepath)){
      // 曲名で再検索
          logtocmd ("fullpass basename $songbasename is not found. Search from Everything DB.: $word\r\n");
          $jsonurl = "http://" . "localhost" . ":81/?search=" . urlencode($word) . "&sort=size&ascending=0&path=1&path_column=3&size_column=4&json=1";
          // logtocmd_cf $jsonurl;
          $json = file_get_html_with_retry($jsonurl, 5);
          $decode = json_decode($json, true);
          if( !isset($decode['results']['0']['name']) ) return false;
          $filepath = $decode['results']['0']['path'] . "\\" . $decode['results']['0']['name'];
          $filepath_utf8= $filepath;
          $filepath = mb_convert_encoding($filepath,"cp932");
          logtocmd ('代わりに「'.$filepath_utf8.'」を再生します'."\n");
      }
    }
    return $filepath;
}
//★

function start_song($db,$id,$addplaytimes = 0){
    global $FOOBARPATH;
    global $MPCPATH;
    global $config_ini;

    readconfig($dbname,$playmode,$playerpath,$foobarpath,$requestcomment,$usenfrequset,$historylog,$waitplayercheckstart,$playerchecktimes,$connectinternet,$usevideocapture,$moviefullscreen,$helpurl,$commenturl_base,$commentroot,$commenturl);

    $row = onerequestinfo_fromid($db,$id);
    if( $row === false){
        return $row;
    }

    // var_dump($row);
    $filetype = check_filetype($db,$id);
    if( $filetype === false ){ return false; }
    if( $filetype == 3 ){
        // URL指定：fullpath をそのまま使用
        $filepath = $row["fullpath"];
        $filepath_utf8 = $filepath;
        if( empty($filepath) ){
            logtocmd("<start_song>URLが空のため再生できません");
            return false;
        }
    }else{
        //★ $filepath = get_fullfilename2($row["fullpath"],$row["songfile"],$filepath_utf8);
        $filepath = get_fullfilename2_local($row["fullpath"],$row["songfile"],$filepath_utf8);  //★
        if( $filepath === false){
            logtocmd($word."<start_song>ファイルが見つかりませんでした、Skipします");
            return false;
        }
    }
    if( $filetype == 2 ){
        // とりあえず動画Playerを終了する。
        mpcstop();
        // audio file
        startfoobarandwait(mb_convert_encoding($filepath,"SJIS","SJIS, UTF-8"),3);
        if ($config_ini['playmode'] == 2){
            sleep(0.5);
            exec("start  \"\" \"".mb_convert_encoding($FOOBARPATH,"SJIS")."\"" . " /pause \n");
        }
    }else{
        // video file
        //logtocmd 'MPC fileopen start '."\n";
        if(mb_strstr($row['kind'],'動画_別プ') != FALSE){
            // web経由でファイル再生
            if(array_key_exists("otherplayer_path",$config_ini) && !empty($config_ini["otherplayer_path"]) ){
                // とりあえず動画Playerを終了する。
                mpcstop();
                // 別Playerを指定している場合、実行を試みる。
                $execcmd="start /b \"\" \"".mb_convert_encoding(urldecode($config_ini["otherplayer_path"]),"SJIS-win")."\"" . " \"$filepath\"\n";
                exec($execcmd);
            }
        }else{
            if($filetype == 3){
                global $ADDPATHCMD;
                global $MPCCMDURL;
                // とりあえず動画Playerを終了する。
                mpcstop();
                $mpcpsflg = mpcpscheck();
                if($mpcpsflg){
                    sleep(1);
                    mpcstop();
                    $mpcpsflg = mpcpscheck();
                    if($mpcpsflg){
                        sleep(1);
                        mpcstop();
                    }
                }
                if ($config_ini['playmode'] == 2){
                    $execcmd="$ADDPATHCMD & start  \"\" \"".$MPCPATH."\"" . " /open \"$filepath\"\n";
                }else {
                    $execcmd="$ADDPATHCMD & start  \"\" \"".$MPCPATH."\"" . " /play \"$filepath\"\n";
                }
                // system('echo %PATH%');
                // echo $execcmd;
                //exec($execcmd);
                $fp = popen($execcmd,'r');
                pclose($fp);
                for($waitcount = 0; $waitcount < 10; $waitcount++){
                    if(mpcrunningcheck($MPCPATH) !== FALSE){
                        $mpc_ready = file_get_html_with_retry($MPCCMDURL, 1, 0, 4, 500);
                        if($mpc_ready !== FALSE){
                            break;
                        }
                    }
                    usleep(300000);
                }
            }else{
                //★movie指定
//★                // MPC起動チェック
//★                if(mpcrunningcheck($playerpath)===FALSE){
//★                    startmpcandwait($playerpath,1);
//★                }
            }
            /**** ここに再生前にPlayer操作を行う処理を入れる ****/
            /* key change */
            global $MPCCMDURL;
            global $MPCSTATURL;
                    //★ 一時停止状態でファイルを開く。URL指定は上の filetype==3 ブロックで開済みのためスキップ。
                    if($filetype != 3){  //★
                    global $ADDPATHCMD;  //★
                    $execcmd="$ADDPATHCMD & start  \"\" \"".$MPCPATH."\"" . " /open \"$filepath_utf8\"\n";  //★
                    $fp = popen($execcmd,'r');
                    pclose($fp);
                    }  //★

            //★ MPCの再生開始時の音量制御（基準音量への復帰 + 制作者別音量増減の相対適用）
            //   実体は mpcctrl_func.php の apply_start_volume() を参照。
            apply_start_volume($row);
            //★ 音声トラックの切替が無いor１回の場合、再生開始を遅延させる。
            if($row["track"] == 0){  //★
              sleep(1);  //★
            }  //★
            if($row["track"] == 1){  //★
              sleep(1);  //★
            }  //★
            if(array_key_exists("track" , $row)){
                mpc_trackchange($row["track"]);
            }
            if(array_key_exists("keychange" , $row)){
                mpc_keychange($row["keychange"]);
            }
            if(array_key_exists("audiodelay" , $row) && intval($row["audiodelay"]) !== 0){
                $delay_steps = intval($row["audiodelay"]) / 100;
                if($delay_steps > 0){
                    for($di = 0; $di < $delay_steps; $di++) delay_plus100_mpc();
                } else {
                    for($di = 0; $di < abs($delay_steps); $di++) delay_minus100_mpc();
                }
            }

            /* track change */
            // BGVモードではmuteにする。
            $loop = check_request_loop($db,$id);
            if($loop == 1) {
                global $config_ini;

                toggle_mute_mpc();
                // BGV スタートコマンドを実行する。
                if( array_key_exists('BGVCMDSTART',$config_ini) && !empty($config_ini['BGVCMDSTART']) ){
                    $cmd = urldecode($config_ini['BGVCMDSTART']);
                    if(strpbrk($cmd,'/:*?"><|')){
                        logtocmd("BGV開始時実行コマンドにファイルに使用不可能な文字が含まれています:".$cmd);
                    }else if(file_exists($cmd)){
                        exec($cmd);
                    }else {
                        logtocmd("BGV開始時実行コマンドが見つかりません:".$cmd);
                    }
                }
            }
            // 再生開始
            print($filepath_utf8."を再生します。\n\n");  //★
            sleep(2);  //★
            commentpost_v4("rqlst", "0", $commenturl);  //★
            sleep(1);  //★
            file_get_html_with_retry($MPCCMDURL."?wm_command=887");
        }
    }
    $db->beginTransaction();
    $sql = "UPDATE requesttable set nowplaying = \"再生中\", playtimes = ".($row["playtimes"] + $addplaytimes )."  WHERE id = $id ";
    $ret = $db->exec($sql);
    if (! $ret ) {
        logtocmd("再生中 への変更に失敗しました。<br>");
    }
    $db->commit();
    notify_requestlist_update();
    autoopenbingo($id); 
    return true;
}

function check_end_song($db,$id,$playerchecktimes,$playmode,$commenturl){

    $exit = 1;
    $kind = check_filetype ($db,$id);
    $loopflg = check_request_loop($db,$id);
    $stat = 2;
    while($exit == 1)
    {
       //★ echo ".";
       // db statusを確認
       $stat = check_nowplaying_state ($db,$id);
       if($stat === 3 ){  // 停止中
           break;
       }else if( $stat === 7) { // 変更中
           logtocmd("再生中曲差し替えを検出\n");
           start_song($db,$id,0);
       }else if( $stat === false ) {
           break;
       }
       
       if( $kind === 1 || $kind === 3){
           runningcheck_mpc($db,$id,$playerchecktimes,$commenturl);
       }else if( $kind === 2) {
           runningcheck_audio($db,$id,$playerchecktimes);
       }else {
           break;
       }
       $stat = check_nowplaying_state ($db,$id);
       if( $stat === 7) { // 変更中
           logtocmd("再生中曲差し替えを検出\n");
           start_song($db,$id,0);
           continue;
       }else if( $stat === false ) {
           break;
       }
       if($loopflg >= 1) {
           song_start_again($db,$id);
       }else {
           break;
       }
       workcheck_pfwd();
       workcheck_andrestartxampp();
    }
    $stat = check_nowplaying_state ($db,$id);
    song_stop( $kind , $stat);
    // BGVモードではmuteを解除する。
    if($loopflg == 1) {
        global $config_ini;

        toggle_mute_mpc();
        // BGV ストップコマンドを実行する。
        if( array_key_exists('BGVCMDEND',$config_ini) && !empty($config_ini['BGVCMDEND']) ){
            $cmd = urldecode($config_ini['BGVCMDEND']);
            if(strpbrk($cmd,'/:*?"><|')){
                logtocmd("BGV終了時実行コマンドにファイルに使用不可能な文字が含まれています:".$cmd);
            }else if(file_exists($cmd)){
                exec($cmd);
            }else {
                logtocmd("BGV終了時実行コマンドが見つかりません:".$cmd);
            }
        }
    }

}

function runningcheck_mpc($db,$id,$playerchecktimes,$commenturl){

   global $MPCSTATURL;
   // get MPC status
   $exit = 1;
   $startonce = false;
   while($exit == 1)
   {
       // db statusを確認
       $stat = check_nowplaying_state ($db,$id);
       if($stat === 3 ){
           break;
       }
       if($stat === 7 ){
           break;
       }else if($stat === 4 ){
           break; //再生済
       }else if( $stat === false ) {
           break;
       }
       
       // MPCの状態取得3回チャレンジする
       for($loopcount = 0 ; $loopcount < $playerchecktimes ; $loopcount ++){
          $mpcstat = file_get_html_with_retry($MPCSTATURL, 5);
          if( $mpcstat === FALSE) {
              sleep(1);
              continue;
          }else{
              break;
          }
       }
       if($loopcount >= $playerchecktimes ){
           logtocmd("maybe stop player\n");
           break;
       }
       $mpsctat_array = explode('&bull', $mpcstat );
       // var_dump($mpsctat_array);
       $etime_a =  explode('/', trim($mpsctat_array[2], ' ;') );
       // var_dump($etime_a);
       $playtime_a =  explode(':', $etime_a[0] );
       $totaltime_a =  explode(':', $etime_a[1] );
       $playtime = $playtime_a[0]*60*60 + $playtime_a[1]*60 + $playtime_a[2];
       $totaltime = $totaltime_a[0]*60*60 + $totaltime_a[1]*60 + $totaltime_a[2];
       //★ 終了時間を丁度に変更
       if($startonce && ( $playtime == $totaltime ) ){  //★
           sleep(2);
           commentpost_v4("rqlst", "1", $commenturl);  //★
           break;  //★
       }  //★

       if($playtime > 1 ) $startonce = true;
       // logtocmd "DEBUG : $mpsctat_array[2], $playtime : $totaltime \n";
       workcheck_pfwd();
       workcheck_andrestartxampp();

       sleep(1.0);
   }
}

function autoopenbingo($id){
    global $config_ini;
    
    $usebingo=false;
    if(array_key_exists("usebingo",$config_ini)){
        if($config_ini["usebingo"]==1 ){
           $usebingo=true;
        }
    }
    if(!$usebingo) return;
    
    $bingoinfo = new SongBingo();
    $bingoinfo->initbingodb('songbingo.db'); 
    $bingoinfo->autoopen( $id );
    unset($bingoinfo);
    return;
      
}

/******** ここからメイン処理 ********/
while(1){
    logtocmd_dbg( '全体ループ開始'."\n");
     //config 再読込
     readconfig($dbname,$playmode,$playerpath,$foobarpath,$requestcomment,$usenfrequset,$historylog,$waitplayercheckstart,$playerchecktimes,$connectinternet,$usevideocapture,$moviefullscreen,$helpurl,$commenturl_base,$commentroot,$commenturl);
     if(! empty($playerpath)){
        $MPCPATH = $playerpath;
     }
     if( empty($waitplayercheckstart)){
        $waitplayercheckstart = 5;
     }
     if( empty($playerchecktimes)){
        $playerchecktimes = 3;
     }
     $playercommandname = basename($playerpath);
    logtocmd_dbg( '全体ループ開始:config読み込み完了'."\n");

    // 会の終わり (区切り) で「小休止を入れる」にした時刻を過ぎていたら、次の曲を選ぶ前に
    // 小休止を入れる (予約一覧の取得からも入る。二重には入らない)
    require_once __DIR__ . '/function_session_end.php';
    if (session_end_auto_pause($db, $config_ini) > 0) {
        logtocmd("区切りの時刻になったため、小休止を入れました\n");
    }
    
    
    $played = 5;  // 5:no next song wait sec. 1: played and next song wait sec.
    
    $nosong = 0;
    $nextplayingtimes=0;
    
    
    // 手動再生開始の場合、ボタンが押されるまで待つ処理をこのあたりに入れる予定。
    
    if( $playmode == 5 ){
        $sql = "SELECT * FROM requesttable  WHERE NOT kind = 'カラオケ配信' ORDER BY reqorder ASC ";
        $select = $db->query($sql);
        $allrequest = $select->fetchAll(PDO::FETCH_ASSOC);
        $select->closeCursor();
        $playid = -1;
        
        if(count($allrequest) == 0 ){
            $nosong = 1;
        }else {
            $playid = $allrequest[mt_rand(0, (count($allrequest)))]['id'];
            //logtocmd "DEBUG : id: $playid, cmd :[mt_rand(0, (".(count($allrequest)).")]['id']\n";
            $sql = "SELECT * FROM requesttable  WHERE id = $playid ORDER BY reqorder ASC ";
            $select = $db->query($sql);
            $rowall = $select->fetchAll(PDO::FETCH_ASSOC);
            $select->closeCursor();        }
    }
    elseif( $playmode == 4 ){
        
        $sql = "SELECT * FROM requesttable  WHERE NOT kind = 'カラオケ配信' ORDER BY reqorder ASC ";
        $select = $db->query($sql);
        $allrequest = $select->fetchAll(PDO::FETCH_ASSOC);
        $select->closeCursor();
        $lastplayid = -1;
        if(isset($playid)){
            $lastplayid = $playid;
        }
        $playid = -1;
        
        if(count($allrequest) == 0 ){
            $nosong = 1;
        }else {
            for($check_playtimes = 0; $check_playtimes<4096 ; $check_playtimes++ ){
                $ptcounter = 0;
                $ptarray = array();
                for($i=0; $i<count($allrequest); $i++)
                {
                    $a=$allrequest[$i]['playtimes'];
                      //logtocmd("DEBUG : i: $i, check_playtimes: $check_playtimes, row[pt]: $a, lastplayid: $lastplayid \n");
                    if($allrequest[$i]['playtimes'] == $check_playtimes) {
                        $ptarray[] = $allrequest[$i];
                        //logtocmd('add ptarray\n');
                        //var_dump($ptarray);
                    }
                }
                if(count($ptarray) === 0) continue;
                
                if($check_playtimes === 0){
                    // if playtimes is 0, use oldest request
                    $playid = $ptarray[0]['id'];
                    break;
                }else {
                    // if playtimes isnot 0, use random request
                    $playid = $ptarray[mt_rand(0, (count($ptarray)-1))]['id'];
                    if($playid == $lastplayid ){ // ランダムで選んだ結果前回と同じ曲だった
                        if(count($allrequest) <= 1 ) break; // リストが1曲だけの場合同じ曲を繰り返す
                        if(count($ptarray) > 1 ){  // 同一プレイ回数の曲がある場合
                            $check_playtimes--;
                            continue;  // もう一度ランダムに選択してみる
                        }else {                    // 同一プレイ回数の曲がない場合
                            // プレイ回数を更新して再チェック
                            $nextplayingtimes = minimum_playtimescheck_withoutme($allrequest,$playid) ;
                            $sql = "UPDATE requesttable set  playtimes = $nextplayingtimes WHERE id = $playid ";
                            $ret = $db->exec($sql);
                            if (! $ret ) {
                                logtocmd("id : $playid の再生回数 $nextplayingtimes への変更に失敗しました。<br>\n");
                            }
                            continue;
                        }
                    }
                    break;
                }
            }
            if( $check_playtimes >= 4096 ){
                logtocmd(" internal error, check_playtimes becomes 4096 : $check_playtimes\n");
                var_dump($ptarray);
            }
            if( $playid != -1){
                $sql = "SELECT * FROM requesttable  WHERE id = $playid ORDER BY reqorder ASC ";
                $select = $db->query($sql);
                $rowall = $select->fetchAll(PDO::FETCH_ASSOC);
                $select->closeCursor();
            }
            $nextplayingtimes = minimum_playtimescheck_withoutme($allrequest,$playid);
        }
        
    }else {
        // 再生中となっている項目があるかチェック
        $sql = "SELECT * FROM requesttable  WHERE nowplaying = '再生中' ORDER BY reqorder ASC ";
        $select = $db->query($sql);
        $rowall = $select->fetchAll(PDO::FETCH_ASSOC);
        $select->closeCursor();
        if(count($rowall) == 0){
            // 未再生の項目を検索
            $sql = "SELECT * FROM requesttable  WHERE nowplaying = '未再生' ORDER BY reqorder ASC ";
            $select = $db->query($sql);
            $rowall = $select->fetchAll(PDO::FETCH_ASSOC);
            $select->closeCursor();
        }
    }
    logtocmd_dbg( 'ファイル再生準備開始'."\n");

    if(count($rowall) > 0 ) {
    $row=$rowall[0];
    if ($nosong == 1 ) {
        //break;
    }
     $word=$row['songfile'];
     $l_id=$row['id'];
     $l_fullpath=$row['fullpath'];
     $l_kind=$row['kind'];
     $l_playtimes=$row['playtimes'];
     $l_nowplaying=$row['nowplaying'];

     // 次の曲を選んだら、すぐに「再生中」にする。
     // 再生開始の処理（ファイルの検索、プレーヤーの起動、音量や音声トラックの設定など）には
     // 数秒から十数秒かかり、その間「未再生」のままだと、自動並べ替えで新しいリクエストが
     // この曲より前に入ってしまう。
     // $l_nowplaying は選んだ時点の値のままにしておき、このあとの分岐は従来どおり再生開始の処理へ進む。
     if($l_nowplaying === '未再生'){
         $sql = "UPDATE requesttable set nowplaying = \"再生中\" WHERE id = $l_id AND nowplaying = '未再生' ";
         $ret = $db->exec($sql);
         if ($ret === false) {
             logtocmd("再生中 への変更に失敗しました。<br>");
         }
         notify_requestlist_update();
     }
     //$select->closeCursor();

     //config 再読込
     readconfig($dbname,$playmode,$playerpath,$foobarpath,$requestcomment,$usenfrequset,$historylog,$waitplayercheckstart,$playerchecktimes,$connectinternet,$usevideocapture,$moviefullscreen,$helpurl,$commenturl_base,$commentroot,$commenturl);
     if(! empty($playerpath)){
        $MPCPATH = $playerpath;
     }
     if( empty($waitplayercheckstart)){
        $waitplayercheckstart = 5;
     }
     if( empty($playerchecktimes)){
        $playerchecktimes = 3;
     }
       
       $loopflg = check_request_loop($db,$l_id);
       if( (strcmp ($l_kind , "カラオケ配信") === 0)  && ($loopflg != 1 ))
       {
          global $config_ini;

          if($l_nowplaying === '再生中' ){
              logtocmd("再生中(カラオケ配信)を検出。終了待ち\n");
          }else{
              if( array_key_exists('DeliveryCMD',$config_ini) && !empty($config_ini['DeliveryCMD']) ){
                  $cmd = urldecode($config_ini['DeliveryCMD']);
                  if(strpbrk($cmd,'/:*?"><|')){
                      logtocmd("配信開始時実行コマンドにファイルに使用不可能な文字が含まれています:".$cmd);
                  }else if(file_exists($cmd)){
                      exec($cmd);
                  }else {
                      logtocmd("配信開始時実行コマンドが見つかりません:".$cmd);
                  }
              }
              if( array_key_exists('usevideocapture',$config_ini) && ( $config_ini['usevideocapture'] == 1 || $config_ini['usevideocapture'] == 3)){ 
                  captureviewstart($playerpath,1);
              }
              $db->beginTransaction();
              $sql = "UPDATE requesttable set nowplaying = \"再生中\" WHERE id = $l_id ";
              $ret = $db->exec($sql);
              if (! $ret ) {
              	logtocmd("再生中 への変更に失敗しました。<br>");
              }
              $db->commit();
              notify_requestlist_update();
              autoopenbingo($l_id); 
          }        
          // カラオケ配信になっている場合、リクエストのリストで再生済みに変更されるまで待機する
          logtocmd("カラオケ配信終了待ち。「曲終了」ボタンを押すか、再生状況が「再生済」に変更されるまで停止\n");
          runningcheck_shop_karaoke($db,$l_id);
          if( array_key_exists('DeliveryCMD',$config_ini) && !empty($config_ini['DeliveryCMD']) && array_key_exists('DeliveryCMDEND',$config_ini) && !empty($config_ini['DeliveryCMDEND']) ){
              $cmd = urldecode($config_ini['DeliveryCMDEND']);
              if(strpbrk($cmd,'/:*?"><|')){
                  logtocmd("配信終了時実行コマンドにファイルに使用不可能な文字が含まれています:".$cmd);
              }else if(file_exists($cmd)){
                  exec($cmd);
              }else {
                  logtocmd("配信終了時実行コマンドが見つかりません:".$cmd);
              }
          } 
          if (array_key_exists('usevideocapture',$config_ini) )  {
              if($config_ini['usevideocapture'] == 3 ){
                 captureviewstop();
              } else if($config_ini['usevideocapture'] == 1 ){
                  // ビデオキャプチャーデバイスでは、画面を画面いっぱいに引きのばしたのを戻す(GV-USB2では縦長になるので)
                  $stretchvideo = true;
                  if(array_key_exists("stretchvideo", $config_ini)) {
                      if($config_ini["stretchvideo"] != 1){
                          $stretchvideo = false;
                      }
                  }
                  if($stretchvideo) {
                      global $MPCCMDURL;
                      $mpcstat = file_get_html_with_retry($MPCCMDURL."?wm_command=839",5,1);
                  }
                  $toggled3dfullscreen = false;
                  if(array_key_exists("toggled3dfullscreen", $config_ini)) {
                      if($config_ini["toggled3dfullscreen"] == 1){
                          $toggled3dfullscreen = true;
                      }
                  }
                  if($toggled3dfullscreen) {
                      global $MPCCMDURL;
                      $mpcstat = file_get_contents($MPCCMDURL."?wm_command=1023");
                  }
              }
          }
       }else if( (strcmp ($l_kind , "小休止") === 0))
       {
          global $config_ini;

          if($l_nowplaying === '再生中' ){
              logtocmd("再生中(小休止)を検出。終了待ち\n");
          }else{
              $db->beginTransaction();
              $sql = "UPDATE requesttable set nowplaying = \"再生中\" WHERE id = $l_id ";
              $ret = $db->exec($sql);
              if (! $ret ) {
              	logtocmd("再生中 への変更に失敗しました。<br>");
              }
              $db->commit();
              notify_requestlist_update();
              autoopenbingo($l_id); 
          }        
          // 小休止になっている場合、リクエストのリストで再生済みに変更されるまで待機する
          logtocmd("小休止終了待ち。「曲終了」ボタンを押すか、再生状況が「再生済」に変更されるまで停止\n");
          runningcheck_shop_karaoke($db,$l_id);
       }else
       {
    logtocmd_dbg( 'カラオケ配信ではないファイル再生準備開始'."\n");
       $ft = check_filetype ($db,$l_id);
       if( $ft !== 3){
           //★ $filepath = get_fullfilename2($l_fullpath,$word,$filepath_utf8);
           $filepath = get_fullfilename2_local($l_fullpath,$word,$filepath_utf8);
    //logtocmd "Debug filepath: $filepath\r\n";
       }else {
            // logtocmd $l_kind;
            $filepath = $l_fullpath;
            $filepath_utf8= $filepath;
       }
       if($filepath === false ){
           logtocmd($word."ファイルが見つかりませんでした、Skipします\nファイルが入ったHDDが認識しなくなっているかもしれません");
       }else{
           
           // 拡張子をチェックしてPlayerを選択
           $filetype = check_filetype ($db,$l_id);
           if($l_nowplaying === '再生中' ){
                   logtocmd("再生中を検出。現在の曲の終了待ち\n");
           }else{
    logtocmd_dbg( 'ID指定ファイル再生開始'."\n");
               //★ 予約を入れたときに予約一覧を表示する。（消えている場合があるため。）
               commentpost_v4("rqlst", "1", $commenturl);  //★
echo "\n".date("H時i分s秒" )."start song start ".__LINE__;
               start_song($db,$l_id,1);
echo "\n".date("H時i分s秒" )."start song stop ".__LINE__;
    logtocmd_dbg( 'ID指定ファイル再生開始完了'."\n");
               if($filetype == 3){
                   sleep(10); // URL指定はさらに10秒待ち 
               } 
               sleep($waitplayercheckstart); // Player 起動待ち
               // 再生時コメント表示
               if(commentenabledcheck()){
                   $nm=$row['singer'];
                   $msg=$row['comment'];
                   $col = 'FFFFFF';
                   $size = 3;

                   commentpost_v3($nm,$col,$size,$msg,$commenturl);
               }
           }
           if(mb_strstr($l_kind,'動画_別プ') != FALSE){
               // カラオケ配信になっている場合、リクエストのリストで再生済みに変更されるまで待機する
               logtocmd("別Player終了待ち。「曲終了」ボタンを押すか、再生状況が「再生済」に変更されるまで停止\n");
               runningcheck_shop_karaoke($db,$l_id);
               if(array_key_exists("otherplayer_path",$config_ini) && !empty($config_ini["otherplayer_path"]) ){
                   $opcmd = mb_convert_encoding(basename(urldecode($config_ini["otherplayer_path"])),"SJIS-win");
//                   print $opcmd;
                   $pscheck_cmd='taskkill  /im '.$opcmd.' -f';
//                   print $pscheck_cmd;
                   exec($pscheck_cmd);
               }
           }else{
               logtocmd_dbg( 'Enter check_end_song'."\n");
               check_end_song($db,$l_id,$playerchecktimes,$playmode,$commenturl);
               logtocmd_dbg( 'Exit check_end_song'."\n");
           }
           //logtocmd 'running check finished 終了'."\n";
       
        } // if($filepath === false )
        } // if( (strcmp ($l_kind , "カラオケ配信") === 0)  && ($loopflg != 1 ))



        $sql = "UPDATE requesttable set nowplaying = \"再生済\" WHERE id = $l_id ";
//     $sql = "UPDATE requesttable set nowplaying = \"未再生\" WHERE nowplaying = \"再生中\" AND songfile = '$word' ";
        logtocmd_dbg( '再生済みに状態変更開始:'.$sql."\n");
        $ret = $db->exec($sql);
        if (! $ret ) {
            logtocmd("再生済への変更に失敗しました。<br>");
        }
        // 現在再生中だったもの以外に再生中となっていたものがあれば再生済？に変更する。(これで再生中になるのは常に0～1件になるはず)
        $sql = "UPDATE requesttable set nowplaying = \"再生済？\" WHERE nowplaying = \"再生中\" ";
        $ret = $db->query($sql);
        if (! $ret ) {
            logtocmd("再生済？ への変更に失敗しました。<br>");
        }
        logtocmd_dbg( '再生済みに状態変更終了:'.$sql."\n");
        notify_requestlist_update();
//     $db=null;
//     sleep(1);
        $played=1;

//        break;
        //★ 曲終了時は常に予約画面を表示する。
        commentpost_v4("rqlst", "1", $commenturl);  //★
    }
    
    if( $played === 5)
    {  //★
    //★ logtocmd("no next song, waiting...<br>\n");
        logtocmd(date("Y/m/d H:i:s")."：次の曲がありません。 予約待機中です...\n");  //★
        commentpost_v4("rqlst", "1", $commenturl);  //★待機中は常に予約一覧を表示
        //commentpost_v4("rqlst", "0", $commenturl);  //★予約一覧をすぐに消す（デバッグ用）
    }  //★
    logtocmd_dbg( '全体ループラスト（プロセスチェック開始)'."\n");
    workcheck_pfwd();
    workcheck_andrestartxampp();
    logtocmd_dbg( '全体ループラスト:'.$played."秒待ち\n");
    sleep($played);
//     break;

}
?>