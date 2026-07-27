<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$auth = require __DIR__ . '/auth_config.php';
$app = require $auth['app_config'];
$key = $auth['session_user_id_key'] ?? 'user_id';
if (empty($_SESSION[$key])) {
    $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? 'check_mail_server.php';
    header('Location: login.php'); exit;
}
try {
    $pdo = new PDO($app['db']['dsn'], $app['db']['user'], $app['db']['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $st=$pdo->prepare("SELECT u.id,u.username,u.firstname,u.lastname FROM user u JOIN account a ON a.user_id=u.id AND a.activ=1 JOIN role r ON r.id=a.role_id AND r.activ=1 WHERE u.id=:id AND u.activ=1 AND r.role=:role LIMIT 1");
    $st->execute([':id'=>(int)$_SESSION[$key],':role'=>$auth['required_role']]);
    $adminUser=$st->fetch(PDO::FETCH_ASSOC);
    if(!$adminUser){ http_response_code(403); exit('Zugriff verweigert: Administratorrolle erforderlich.'); }
} catch(Throwable $e){ http_response_code(500); exit('Berechtigungsprüfung fehlgeschlagen: '.htmlspecialchars($e->getMessage())); }
