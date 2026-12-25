<?php
require_once 'commonfunc.php';
require_once 'configauth_class.php';
$configauth = new ConfigAuth();

if (!isset($_SERVER['PHP_AUTH_USER'])) {
    header('WWW-Authenticate: Basic realm="Please use username admin."');
    die('設定画面の表示にはログインが必要です');
}
if ($_SERVER['PHP_AUTH_USER'] !== 'admin') {
    header('WWW-Authenticate: Basic realm="Configuration page authorization."');
    die('設定画面の表示にはログインが必要です');
}
if (!$configauth->check_auth($_SERVER['PHP_AUTH_PW'] ?? '')) {
    header('WWW-Authenticate: Basic realm="Configuration page authorization."');
    die('設定画面の表示にはログインが必要です');
}

require_once 'easyauth_class.php';
$easyauth = new EasyAuth();
$easyauth->do_eashauthcheck();

// 処理はアプリの管理者設定 (/api/admin_action.php) と共用
require_once 'function_admin_actions.php';
$result = admin_action_update_durations($db, $config_ini);
$updated = $result['updated'];
$skipped = $result['skipped'];
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta http-equiv="refresh" content="3; url=init.php">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>曲の長さ一括更新</title>
<link href="css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<?php shownavigatioinbar(); ?>
<div class="container" style="margin-top:20px;">
  <h3>曲の長さを一括更新しました</h3>
  <p>更新：<strong><?php echo $updated; ?></strong> 件 ／ スキップ：<strong><?php echo $skipped; ?></strong> 件</p>
  <p class="text-muted">（ファイルが見つからない・長さが取得できない場合はスキップされます）</p>
  <p>3秒後に設定画面に戻ります。</p>
  <a href="init.php" class="btn btn-default">すぐに戻る</a>
</div>
</body>
</html>
