<?php
declare(strict_types=1);

session_start();
if (empty($_SESSION['user_id'])) { header('Location: admin/login.php'); exit; }

$projectRoot = __DIR__;
$classDir = $projectRoot . '/library/php/classes';
$configFile = $classDir . '/config.php';

if (!is_file($configFile)) {
    http_response_code(500);
    exit('Konfigurationsdatei fehlt: ' . htmlspecialchars($configFile, ENT_QUOTES, 'UTF-8'));
}

$config = require $configFile;
$transportConfigFile = $classDir . '/mail_transport.php';
$transportConfig = is_file($transportConfigFile) ? require $transportConfigFile : [];
$_SESSION['phase0_csrf'] ??= bin2hex(random_bytes(24));

function h(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function connectDatabase(array $config): PDO
{
    return new PDO(
        (string)$config['db']['dsn'],
        (string)$config['db']['user'],
        (string)$config['db']['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}

function readMailLog(string $file): array
{
    if (!is_file($file) || filesize($file) === 0) {
        return [];
    }

    $content = trim((string)file_get_contents($file));
    if ($content === '') {
        return [];
    }

    $records = [];
    $buffer = '';
    $depth = 0;
    $inString = false;
    $escaped = false;

    foreach (str_split($content) as $char) {
        $buffer .= $char;
        if ($inString) {
            if ($escaped) {
                $escaped = false;
            } elseif ($char === '\\') {
                $escaped = true;
            } elseif ($char === '"') {
                $inString = false;
            }
            continue;
        }
        if ($char === '"') {
            $inString = true;
        } elseif ($char === '{') {
            $depth++;
        } elseif ($char === '}') {
            $depth--;
            if ($depth === 0) {
                $decoded = json_decode(trim($buffer), true);
                if (is_array($decoded)) {
                    $records[] = $decoded;
                }
                $buffer = '';
            }
        }
    }

    return array_reverse($records);
}

function resultToArray(mixed $result): mixed
{
    if (is_object($result)) {
        return json_decode(json_encode($result, JSON_UNESCAPED_UNICODE), true);
    }
    return $result;
}

function collectUploadedAttachments(array $files, string $uploadDir): array
{
    $attachments = [];
    if (!isset($files['name']) || !is_array($files['name'])) {
        return $attachments;
    }
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
        throw new RuntimeException('Das temporäre Anhangsverzeichnis konnte nicht angelegt werden.');
    }
    $allowedExtensions = ['pdf','txt','csv','jpg','jpeg','png','gif','doc','docx','xls','xlsx','zip'];
    $maxFileSize = 10 * 1024 * 1024;
    $maxFiles = 20;
    foreach ($files['name'] as $i => $originalName) {
        $error = (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Uploadfehler bei ' . basename((string)$originalName) . ' (Code ' . $error . ').');
        }
        if (count($attachments) >= $maxFiles) {
            throw new RuntimeException('Es sind höchstens ' . $maxFiles . ' Anhänge erlaubt.');
        }
        $size = (int)($files['size'][$i] ?? 0);
        if ($size < 1 || $size > $maxFileSize) {
            throw new RuntimeException('Der Anhang ' . basename((string)$originalName) . ' ist leer oder größer als 10 MB.');
        }
        $safeName = basename((string)$originalName);
        $extension = strtolower(pathinfo($safeName, PATHINFO_EXTENSION));
        if (!in_array($extension, $allowedExtensions, true)) {
            throw new RuntimeException('Nicht erlaubter Dateityp: ' . $safeName);
        }
        $tmpName = (string)($files['tmp_name'][$i] ?? '');
        if (!is_uploaded_file($tmpName)) {
            throw new RuntimeException('Der Upload von ' . $safeName . ' ist ungültig.');
        }
        $target = $uploadDir . '/' . bin2hex(random_bytes(8)) . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $safeName);
        if (!move_uploaded_file($tmpName, $target)) {
            throw new RuntimeException('Der Anhang ' . $safeName . ' konnte nicht gespeichert werden.');
        }
        $attachments[] = ['path' => $target, 'name' => $safeName, 'size' => $size];
    }
    return $attachments;
}

$errors = [];
$notices = [];
$testResult = null;
$pdo = null;
$roles = [];
$users = [];
$dbStats = [];
$messageRows = [];
$mailLog = [];
$mailLogFile = (string)($config['mail_log'] ?? ($projectRoot . '/logs/mail.log'));

try {
    $pdo = connectDatabase($config);

    // Die Originalklassen erwarten relative Pfade ab library/php/classes.
    chdir($classDir);
    require_once $classDir . '/functions.php';
    require_once $classDir . '/Message.php';
    require_once $classDir . '/InformUser.php';

    $roles = $pdo->query(
        'SELECT id, role, sender, sender_email FROM role WHERE activ = 1 ORDER BY id'
    )->fetchAll();
    $users = $pdo->query(
        "SELECT id, username, CONCAT(firstname, ' ', lastname) AS name, email, opt_in, activ FROM user ORDER BY id"
    )->fetchAll();

    $dbStats = [
        'Datenbank' => (string)$pdo->query('SELECT DATABASE()')->fetchColumn(),
        'Rollen' => (int)$pdo->query('SELECT COUNT(*) FROM role')->fetchColumn(),
        'Benutzer' => (int)$pdo->query('SELECT COUNT(*) FROM user')->fetchColumn(),
        'Rollenzuordnungen' => (int)$pdo->query('SELECT COUNT(*) FROM account')->fetchColumn(),
        'Nachrichten' => (int)$pdo->query('SELECT COUNT(*) FROM message')->fetchColumn(),
        'Nachrichtenempfänger' => (int)$pdo->query('SELECT COUNT(*) FROM message_user')->fetchColumn(),
    ];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $csrf = (string)($_POST['csrf'] ?? '');
        if (!hash_equals((string)$_SESSION['phase0_csrf'], $csrf)) {
            throw new RuntimeException('Die Sicherheitsprüfung der Anfrage ist fehlgeschlagen.');
        }

        $action = (string)($_POST['action'] ?? '');

        if ($action === 'clear_mail_log') {
            if (is_file($mailLogFile)) {
                file_put_contents($mailLogFile, '');
            }
            $notices[] = 'Das simulierte E-Mail-Protokoll wurde geleert.';
        } elseif ($action === 'send_test') {
            $mode = (string)($_POST['message_behavior'] ?? 'email');
            $fromType = (string)($_POST['from_type'] ?? 'role');
            $fromId = max(0, (int)($_POST['from_id'] ?? 0));
            $toType = (string)($_POST['to_type'] ?? 'user');
            $toId = max(0, (int)($_POST['to_id'] ?? 0));
            $isIntern = isset($_POST['is_intern']);
            $titleEmail = trim((string)($_POST['title_email'] ?? 'Phase-0 E-Mail-Test'));
            $titleMessage = trim((string)($_POST['title_message'] ?? 'Phase-0 Nachrichtentest'));
            $contentEmail = (string)($_POST['content_email'] ?? '<p>Testinhalt der E-Mail.</p>');
            $contentMessage = (string)($_POST['content_message'] ?? '<p>Testinhalt der internen Nachricht.</p>');
            $uploadedAttachments = collectUploadedAttachments($_FILES['attachments'] ?? [], $projectRoot . '/runtime_uploads');

            $allowedModes = ['email', 'message', 'both', 'intelligent'];
            if (!in_array($mode, $allowedModes, true)) {
                throw new InvalidArgumentException('Ungültiger Nachrichtenmodus.');
            }
            if (!in_array($fromType, ['role', 'user'], true) || $fromId < 1) {
                throw new InvalidArgumentException('Bitte einen gültigen Absender auswählen.');
            }
            if (!in_array($toType, ['role', 'user'], true) || $toId < 1) {
                throw new InvalidArgumentException('Bitte einen gültigen Empfänger auswählen.');
            }

            $fromRole = $fromType === 'role' ? $fromId : 0;
            $fromUser = $fromType === 'user' ? $fromId : 0;
            $toRole = $toType === 'role' ? $toId : 0;
            $toUser = $toType === 'user' ? $toId : 0;

            $mailCountBefore = count(readMailLog($mailLogFile));
            $messageCountBefore = (int)$pdo->query('SELECT COUNT(*) FROM message')->fetchColumn();
            $messageUserCountBefore = (int)$pdo->query('SELECT COUNT(*) FROM message_user')->fetchColumn();

            $inform = new InformUser(
                $pdo,
                $mode,
                $fromRole,
                $fromUser,
                $toRole,
                $toUser,
                $isIntern
            );

            $rawResult = $inform->sendUserInfo(
                $titleEmail,
                $titleMessage,
                $contentEmail,
                $contentMessage,
                $uploadedAttachments
            );

            $mailCountAfter = count(readMailLog($mailLogFile));
            $messageCountAfter = (int)$pdo->query('SELECT COUNT(*) FROM message')->fetchColumn();
            $messageUserCountAfter = (int)$pdo->query('SELECT COUNT(*) FROM message_user')->fetchColumn();

            $testResult = [
                'modus' => $mode,
                'absender' => [$fromType => $fromId],
                'empfaenger' => [$toType => $toId],
                'intern' => $isIntern,
                'anhaenge' => array_map(fn(array $a): array => ['name' => $a['name'], 'size' => $a['size']], $uploadedAttachments),
                'klassen_rueckgabe' => resultToArray($rawResult),
                'neue_mail_log_eintraege' => $mailCountAfter - $mailCountBefore,
                'neue_message_datensaetze' => $messageCountAfter - $messageCountBefore,
                'neue_message_user_datensaetze' => $messageUserCountAfter - $messageUserCountBefore,
            ];
            foreach ($uploadedAttachments as $attachment) {
                if (is_file($attachment['path'])) {
                    unlink($attachment['path']);
                }
            }
            $notices[] = 'Der Test wurde ausgeführt. Anhänge wurden über PHPMailer an Mailpit übertragen.';
        }
    }

    $messageRows = $pdo->query(
        "SELECT m.id, m.title, m.curr_datetime, m.from_role, m.from_user, m.to_role, m.to_user,
                COUNT(mu.id) AS recipients,
                SUM(CASE WHEN mu.is_read = 0 THEN 1 ELSE 0 END) AS unread
         FROM message AS m
         LEFT JOIN message_user AS mu ON mu.from_message = m.id
         GROUP BY m.id
         ORDER BY m.id DESC
         LIMIT 20"
    )->fetchAll();

    $mailLog = array_slice(readMailLog($mailLogFile), 0, 20);
} catch (Throwable $e) {
    $errors[] = $e->getMessage();
}

$defaultRoleId = isset($roles[0]['id']) ? (int)$roles[0]['id'] : 1;
$defaultUserId = isset($users[3]['id']) ? (int)$users[3]['id'] : ((int)($users[0]['id'] ?? 1));
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>InformUser – Phase 0 Testumgebung</title>
<style>
:root{font-family:Arial,Helvetica,sans-serif;color:#202632;background:#eef1f5}*{box-sizing:border-box}body{margin:0}.page{max-width:1320px;margin:auto;padding:24px}.hero{background:#17263c;color:#fff;padding:24px;border-radius:14px;margin-bottom:18px}.hero h1{margin:0 0 8px}.hero p{margin:0;color:#dbe4ef}.grid{display:grid;grid-template-columns:repeat(12,1fr);gap:16px}.card{grid-column:span 12;background:#fff;border:1px solid #d7dde5;border-radius:12px;padding:18px;box-shadow:0 2px 9px rgba(23,38,60,.05)}.half{grid-column:span 6}.third{grid-column:span 4}.wide{grid-column:span 8}h2{font-size:1.15rem;margin:0 0 14px}h3{font-size:1rem;margin:16px 0 8px}.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}.stat{background:#f5f7fa;border-radius:8px;padding:12px}.stat b{display:block;font-size:1.35rem;margin-top:5px}label{display:block;font-weight:bold;margin:10px 0 5px}input,select,textarea,button{font:inherit}input,select,textarea{width:100%;border:1px solid #bbc5d1;border-radius:7px;padding:9px;background:#fff}textarea{min-height:105px;resize:vertical}.row{display:grid;grid-template-columns:1fr 1fr;gap:12px}.check{display:flex;align-items:center;gap:8px;margin:12px 0}.check input{width:auto}.button{border:0;border-radius:8px;background:#1769aa;color:#fff;padding:11px 16px;cursor:pointer;font-weight:bold}.button.secondary{background:#5d6877}.notice,.error{padding:12px 15px;border-radius:8px;margin:0 0 14px}.notice{background:#e8f5ea;border:1px solid #93c79b}.error{background:#fdecec;border:1px solid #e2a1a1}table{border-collapse:collapse;width:100%;font-size:.92rem}th,td{text-align:left;border-bottom:1px solid #e0e5eb;padding:8px;vertical-align:top}th{background:#f4f6f8}.scroll{overflow:auto}pre{background:#111b29;color:#e8eef6;padding:14px;border-radius:8px;overflow:auto;white-space:pre-wrap;word-break:break-word}.pill{display:inline-block;padding:3px 8px;border-radius:999px;background:#e9eef5;font-size:.8rem}.ok{color:#176b2c}.bad{color:#a32323}.muted{color:#657184;font-size:.9rem}code{background:#edf0f4;padding:2px 5px;border-radius:4px}@media(max-width:900px){.half,.third,.wide{grid-column:span 12}.row,.stats{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="page">
<header class="hero">
<h1>InformUser – konfigurierte Phase-0-Testumgebung</h1>
<p>Datenbank <strong>easyit_leipzig</strong> · PHPMailer-kompatibler Sendmail-Transport über Mailpit · echte Testeinträge in message und message_user · Anhangstest rückwärtskompatibel ergänzt</p>
</header>

<?php foreach ($notices as $notice): ?><div class="notice"><?= h($notice) ?></div><?php endforeach; ?>
<?php foreach ($errors as $error): ?><div class="error"><strong>Fehler:</strong> <?= h($error) ?></div><?php endforeach; ?>

<div class="grid">
<section class="card third">
<h2>Systemstatus</h2>
<p><strong>PHP:</strong> <?= h(PHP_VERSION) ?></p>
<p><strong>Datenbank:</strong> <span class="<?= $pdo ? 'ok' : 'bad' ?>"><?= $pdo ? 'verbunden' : 'nicht verbunden' ?></span></p>
<p><strong>Testbenutzer:</strong> <?= h($_SESSION['user_id']) ?></p>
<p><strong>Mailtransport:</strong> <span class="ok"><?= h($transportConfig['driver'] ?? 'nicht konfiguriert') ?></span></p>
<p><strong>Sendmail-Aufruf:</strong><br><code><?= h($transportConfig['sendmail_command'] ?? '') ?></code></p>
<p><strong>Mailpit:</strong> <a href="<?= h($transportConfig['mailpit_web_url'] ?? 'http://localhost:8025') ?>" target="_blank" rel="noopener">Weboberfläche öffnen</a></p>
<p class="muted">DB: <code>library/php/classes/config.php</code><br>Mail: <code>library/php/classes/mail_transport.php</code></p>
</section>

<section class="card wide">
<h2>Datenbestand</h2>
<div class="stats">
<?php foreach ($dbStats as $label => $value): ?>
<div class="stat"><span><?= h($label) ?></span><b><?= h($value) ?></b></div>
<?php endforeach; ?>
</div>
</section>

<section class="card half">
<h2>Konfigurierter Test</h2>
<form method="post" enctype="multipart/form-data">
<input type="hidden" name="csrf" value="<?= h($_SESSION['phase0_csrf']) ?>">
<input type="hidden" name="action" value="send_test">

<div class="row">
<div>
<label for="message_behavior">Versandmodus</label>
<select id="message_behavior" name="message_behavior">
<option value="email">E-Mail</option>
<option value="message">Interne Nachricht</option>
<option value="both">Beide Kanäle</option>
<option value="intelligent">Intelligent – derzeit leerer Originalzweig</option>
</select>
</div>
<div>
<label class="check"><input type="checkbox" name="is_intern" checked> Interne Ansprache verwenden</label>
</div>
</div>

<div class="row">
<div>
<label for="from_type">Absendertyp</label>
<select id="from_type" name="from_type"><option value="role">Rolle</option><option value="user">Benutzer</option></select>
<label for="from_id">Absender</label>
<select id="from_id" name="from_id">
<optgroup label="Rollen" data-type="role">
<?php foreach ($roles as $role): ?><option value="<?= h($role['id']) ?>" data-type="role" <?= (int)$role['id'] === $defaultRoleId ? 'selected' : '' ?>>Rolle <?= h($role['id']) ?> – <?= h($role['sender']) ?></option><?php endforeach; ?>
</optgroup>
<optgroup label="Benutzer" data-type="user">
<?php foreach ($users as $user): ?><option value="<?= h($user['id']) ?>" data-type="user">Benutzer <?= h($user['id']) ?> – <?= h($user['name']) ?></option><?php endforeach; ?>
</optgroup>
</select>
</div>
<div>
<label for="to_type">Empfängertyp</label>
<select id="to_type" name="to_type"><option value="user">Benutzer</option><option value="role">Rolle</option></select>
<label for="to_id">Empfänger</label>
<select id="to_id" name="to_id">
<optgroup label="Benutzer" data-type="user">
<?php foreach ($users as $user): ?><option value="<?= h($user['id']) ?>" data-type="user" <?= (int)$user['id'] === $defaultUserId ? 'selected' : '' ?>>Benutzer <?= h($user['id']) ?> – <?= h($user['name']) ?> · Opt-in <?= (int)$user['opt_in'] ?></option><?php endforeach; ?>
</optgroup>
<optgroup label="Rollen" data-type="role">
<?php foreach ($roles as $role): ?><option value="<?= h($role['id']) ?>" data-type="role">Rolle <?= h($role['id']) ?> – <?= h($role['role']) ?></option><?php endforeach; ?>
</optgroup>
</select>
</div>
</div>

<label for="title_email">E-Mail-Betreff</label>
<input id="title_email" name="title_email" value="Phase-0 E-Mail-Test">
<label for="content_email">E-Mail-Inhalt</label>
<textarea id="content_email" name="content_email"><p>Dies ist ein konfigurierter Test der unveränderten InformUser-Klasse.</p></textarea>
<label for="attachments">Dateianhänge</label>
<input id="attachments" name="attachments[]" type="file" multiple accept=".pdf,.txt,.csv,.jpg,.jpeg,.png,.gif,.doc,.docx,.xls,.xlsx,.zip">
<p class="muted">Bis zu 20 Dateien, jeweils höchstens 10 MB. Erlaubt: PDF, Text, CSV, Bilder, Word, Excel und ZIP.</p>
<label for="title_message">Titel der internen Nachricht</label>
<input id="title_message" name="title_message" value="Phase-0 Nachrichtentest">
<label for="content_message">Inhalt der internen Nachricht</label>
<textarea id="content_message" name="content_message"><p>Dies ist eine interne Testnachricht der Phase 0.</p></textarea>
<p><button class="button" type="submit">Test jetzt ausführen</button></p>
</form>
</section>

<section class="card half">
<h2>Testergebnis</h2>
<?php if ($testResult === null): ?>
<p class="muted">Noch kein Test in dieser Sitzung ausgeführt.</p>
<?php else: ?>
<pre><?= h(json_encode($testResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre>
<?php endif; ?>
<h3>Interpretation</h3>
<p class="muted">Die bestehende Klasse liefert im Erfolgsfall häufig ein leeres Objekt. Deshalb misst die Testoberfläche zusätzlich die tatsächlich neu entstandenen Mail-Log-, <code>message</code>- und <code>message_user</code>-Einträge.</p>
</section>

<section class="card half">
<h2>Benutzer und Rollen</h2>
<div class="scroll"><table><thead><tr><th>ID</th><th>Benutzer</th><th>E-Mail</th><th>Opt-in</th></tr></thead><tbody>
<?php foreach ($users as $user): ?><tr><td><?= h($user['id']) ?></td><td><?= h($user['name']) ?><br><span class="muted"><?= h($user['username']) ?></span></td><td><?= h($user['email']) ?></td><td><?= h($user['opt_in']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<h3>Rollen</h3>
<div class="scroll"><table><thead><tr><th>ID</th><th>Rolle</th><th>Absender</th><th>E-Mail</th></tr></thead><tbody>
<?php foreach ($roles as $role): ?><tr><td><?= h($role['id']) ?></td><td><?= h($role['role']) ?></td><td><?= h($role['sender']) ?></td><td><?= h($role['sender_email']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
</section>

<section class="card half">
<h2>Interne Nachrichten – letzte 20</h2>
<div class="scroll"><table><thead><tr><th>ID</th><th>Titel</th><th>Absender</th><th>Ziel</th><th>Empfänger</th><th>Ungelesen</th></tr></thead><tbody>
<?php foreach ($messageRows as $row): ?><tr><td><?= h($row['id']) ?></td><td><?= h($row['title']) ?><br><span class="muted"><?= h($row['curr_datetime']) ?></span></td><td>R <?= h($row['from_role']) ?> / U <?= h($row['from_user']) ?></td><td>R <?= h($row['to_role']) ?> / U <?= h($row['to_user']) ?></td><td><?= h($row['recipients']) ?></td><td><?= h($row['unread']) ?></td></tr><?php endforeach; ?>
<?php if (!$messageRows): ?><tr><td colspan="6">Keine Nachrichten vorhanden.</td></tr><?php endif; ?>
</tbody></table></div>
</section>

<section class="card">
<div style="display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap">
<div><h2>Sendmail-/Mailpit-Protokoll – letzte 20</h2><p class="muted">Datei: <code><?= h($mailLogFile) ?></code></p></div>
<form method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['phase0_csrf']) ?>"><input type="hidden" name="action" value="clear_mail_log"><button class="button secondary" type="submit">Mail-Protokoll leeren</button></form>
</div>
<?php if (!$mailLog): ?><p>Noch keine über Mailpit-Sendmail übertragenen E-Mails vorhanden.</p><?php endif; ?>
<?php foreach ($mailLog as $index => $mail): ?>
<details <?= $index === 0 ? 'open' : '' ?>><summary><strong><?= h($mail['subject'] ?? 'Ohne Betreff') ?></strong> · <?= h($mail['timestamp'] ?? '') ?></summary><pre><?= h(json_encode($mail, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre></details>
<?php endforeach; ?>
</section>
</div>
</div>
<script>
function filterOptions(typeSelectId, itemSelectId) {
  const typeSelect = document.getElementById(typeSelectId);
  const itemSelect = document.getElementById(itemSelectId);
  const apply = () => {
    const wanted = typeSelect.value;
    let first = null;
    itemSelect.querySelectorAll('option').forEach(option => {
      const visible = option.dataset.type === wanted;
      option.hidden = !visible;
      option.disabled = !visible;
      if (visible && first === null) first = option;
    });
    if (!itemSelect.selectedOptions.length || itemSelect.selectedOptions[0].disabled) {
      if (first) first.selected = true;
    }
  };
  typeSelect.addEventListener('change', apply);
  apply();
}
filterOptions('from_type', 'from_id');
filterOptions('to_type', 'to_id');
</script>
</body>
</html>
