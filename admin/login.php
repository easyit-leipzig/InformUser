<?php
declare(strict_types=1);
if(session_status()!==PHP_SESSION_ACTIVE) session_start();
$auth=require __DIR__.'/auth_config.php';
if(empty($auth['local_login_enabled'])){http_response_code(404);exit('Lokaler Login deaktiviert.');}
$app=require $auth['app_config'];
$error='';
$_SESSION['login_csrf']??=bin2hex(random_bytes(24));
if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!hash_equals($_SESSION['login_csrf'],(string)($_POST['csrf']??''))) $error='Sicherheitsprüfung fehlgeschlagen.';
  else try{
    $pdo=new PDO($app['db']['dsn'],$app['db']['user'],$app['db']['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $st=$pdo->prepare("SELECT u.id,u.password_hash FROM user u JOIN account a ON a.user_id=u.id AND a.activ=1 JOIN role r ON r.id=a.role_id AND r.activ=1 WHERE u.username=:u AND u.activ=1 AND r.role=:r LIMIT 1");
    $st->execute([':u'=>trim((string)$_POST['username']),':r'=>$auth['required_role']]);
    $u=$st->fetch(PDO::FETCH_ASSOC);
    if(!$u || !password_verify((string)$_POST['password'],(string)$u['password_hash'])) $error='Anmeldung fehlgeschlagen.';
    else{session_regenerate_id(true);$_SESSION[$auth['session_user_id_key']]=(int)$u['id'];$target=$_SESSION['after_login']??'check_mail_server.php';unset($_SESSION['after_login']);header('Location: '.$target);exit;}
  }catch(Throwable $e){$error='Loginfehler: '.$e->getMessage();}
}
function h($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
?><!doctype html><html lang="de"><meta charset="utf-8"><title>Admin-Login</title><style>body{font-family:Arial;background:#eef3f7}.box{max-width:420px;margin:8vh auto;background:#fff;padding:28px;border-radius:12px}input,button{width:100%;box-sizing:border-box;padding:11px;margin:7px 0}button{background:#175b8e;color:#fff;border:0}.err{background:#fee;padding:10px}</style><div class="box"><h1>Administrator-Anmeldung</h1><?php if($error):?><div class="err"><?=h($error)?></div><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=h($_SESSION['login_csrf'])?>"><label>Benutzername</label><input name="username" value="admin" required><label>Passwort</label><input name="password" type="password" required><button>Anmelden</button></form></div></html>
