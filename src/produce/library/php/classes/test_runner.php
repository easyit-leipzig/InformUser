<?php
session_start();
chdir(__DIR__);
require_once __DIR__ . '/functions.php';
$config = require __DIR__ . '/config.php';
$_SESSION['user_id'] = (int) $config['test_user_id'];

header('Content-Type: text/html; charset=UTF-8');

function connectDatabase(array $config): PDO
{
    return new PDO(
        $config['db']['dsn'],
        $config['db']['user'],
        $config['db']['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
}

function out($title, $value): void
{
    echo '<section><h2>' . htmlspecialchars($title) . '</h2><pre>'
       . htmlspecialchars(print_r($value, true)) . '</pre></section>';
}

try {
    $pdo = connectDatabase($config);
    require_once __DIR__ . '/Message.php';
    require_once __DIR__ . '/InformUser.php';

    $action = $_GET['action'] ?? 'status';
    $result = null;

    switch ($action) {
        case 'from-role':
            $inform = new InformUser($pdo, 'email', 1, 0, 0, 4, true);
            $result = $inform->getFromNameEmail(1, 0);
            break;
        case 'from-user':
            $inform = new InformUser($pdo, 'email', 0, 1, 0, 4, true);
            $result = $inform->getFromNameEmail(0, 1);
            break;
        case 'email-user':
            $inform = new InformUser($pdo, 'email', 1, 0, 0, 4, true);
            $result = $inform->sendUserInfo('Phase-0 E-Mail-Test', 'Nicht verwendet', '<p>Test an einen Einzelbenutzer.</p>', 'Nicht verwendet');
            break;
        case 'email-role':
            $inform = new InformUser($pdo, 'email', 1, 0, 3, 0, true);
            $result = $inform->sendUserInfo('Phase-0 Rollenmail', 'Nicht verwendet', '<p>Test an die Rolle student.</p>', 'Nicht verwendet');
            break;
        case 'message-user':
            $inform = new InformUser($pdo, 'message', 1, 0, 0, 4, true);
            $result = $inform->sendUserInfo('Nicht verwendet', 'Phase-0 interne Nachricht', '', '<p>Interne Testnachricht.</p>');
            break;
        case 'both-user':
            $inform = new InformUser($pdo, 'both', 1, 0, 0, 5, true);
            $result = $inform->sendUserInfo('Phase-0 kombinierter Test', 'Phase-0 kombinierter Test', '<p>E-Mail-Anteil.</p>', '<p>Nachrichten-Anteil.</p>');
            break;
        case 'counts':
            $message = new Message();
            $result = [
                'all_messages' => $message->getCountMessages($pdo),
                'user_4_unread' => $message->getCountMessagesPerUser($pdo, 4),
            ];
            break;
        default:
            $result = [
                'database' => $pdo->query('SELECT DATABASE()')->fetchColumn(),
                'roles' => $pdo->query('SELECT COUNT(*) FROM role')->fetchColumn(),
                'users' => $pdo->query('SELECT COUNT(*) FROM user')->fetchColumn(),
                'messages' => $pdo->query('SELECT COUNT(*) FROM message')->fetchColumn(),
                'message_users' => $pdo->query('SELECT COUNT(*) FROM message_user')->fetchColumn(),
            ];
    }
} catch (Throwable $e) {
    $result = ['success' => false, 'error' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()];
}
?><!doctype html>
<html lang="de"><head><meta charset="utf-8"><title>InformUser Phase 0</title>
<style>body{font-family:Arial,sans-serif;max-width:1050px;margin:30px auto;padding:0 20px;background:#f5f6f8;color:#1f2937}nav{display:flex;flex-wrap:wrap;gap:8px;margin:20px 0}a{background:#fff;border:1px solid #ccd2da;border-radius:6px;padding:9px 12px;color:#174ea6;text-decoration:none}section{background:#fff;border:1px solid #d8dde5;border-radius:8px;padding:18px}pre{white-space:pre-wrap;word-break:break-word}</style></head><body>
<h1>InformUser – Phase-0-Testumgebung</h1>
<p>Die Originalklassen bleiben unverändert. E-Mails werden ausschließlich in <code>logs/mail.log</code> protokolliert.</p>
<nav>
<a href="?action=status">Status</a><a href="?action=from-role">Absender Rolle</a><a href="?action=from-user">Absender Benutzer</a><a href="?action=email-user">E-Mail Einzelbenutzer</a><a href="?action=email-role">E-Mail Rolle</a><a href="?action=message-user">Interne Nachricht</a><a href="?action=both-user">Beide Kanäle</a><a href="?action=counts">Nachrichtenzähler</a>
</nav>
<?php out('Testergebnis', $result); ?>
</body></html>
