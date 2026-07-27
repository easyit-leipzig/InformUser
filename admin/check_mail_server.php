<?php
declare(strict_types=1);
require_once __DIR__ . '/admin_guard.php';

/**
 * check_mail_server.php
 *
 * Diagnosewerkzeug für Shared-Hosting-/Alfahosting-Umgebungen.
 * Prüft PHP-Mailkonfiguration, Sendmail, PHPMailer und kontrollierte Testsendungen.
 *
 * WICHTIG:
 * 2. Nach Abschluss der Tests die Datei vom Server löschen.
 * 3. Das Skript führt keine frei eingebbaren Shell-Befehle aus.
 */

// -----------------------------------------------------------------------------
// 1. ZENTRALE KONFIGURATION
// -----------------------------------------------------------------------------

$defaultFromEmail = 'noreply@example.org';
$defaultFromName  = 'Mailserver-Diagnose';
$defaultRecipient = '';

// Optional: fester PHPMailer-Pfad. Leer lassen für automatische Suche.
// Beispiele:
// __DIR__ . '/vendor/autoload.php'
// __DIR__ . '/PHPMailer/src/PHPMailer.php'
$phpMailerAutoload = dirname(__DIR__) . '/library/php/classes/PHPMailer';

// Erlaubt tatsächliche Testsendungen. Bei false werden nur Diagnosen ausgeführt.
$allowSending = true;

// Maximale Größe des automatisch erzeugten Testanhangs.
$testAttachmentBytes = 2048;

// Logdatei im selben Verzeichnis. Muss beschreibbar sein.
$logFile = __DIR__ . '/check_mail_server.log';

// -----------------------------------------------------------------------------
// 2. SICHERHEIT UND BASISFUNKTIONEN
// -----------------------------------------------------------------------------

header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function iniString(string $name): string
{
    $value = ini_get($name);
    return $value === false || $value === '' ? '(leer/nicht gesetzt)' : (string)$value;
}

function boolText(bool $value): string
{
    return $value ? 'Ja' : 'Nein';
}

function statusClass(string $status): string
{
    return match ($status) {
        'ok' => 'ok',
        'warn' => 'warn',
        'error' => 'error',
        default => 'info',
    };
}

function addResult(array &$results, string $group, string $test, string $status, string $details): void
{
    $results[] = [
        'group' => $group,
        'test' => $test,
        'status' => $status,
        'details' => $details,
    ];
}

function writeLog(string $logFile, string $message): void
{
    $line = sprintf("[%s] %s\n", date('c'), $message);
    @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}

function parseCommandExecutable(string $command): string
{
    $command = trim($command);
    if ($command === '') {
        return '';
    }

    if ($command[0] === '"' || $command[0] === "'") {
        $quote = $command[0];
        $end = strpos($command, $quote, 1);
        return $end === false ? trim($command, "\"'") : substr($command, 1, $end - 1);
    }

    $parts = preg_split('/\s+/', $command, 2);
    return $parts[0] ?? '';
}

function findPhpMailer(string $configuredPath): array
{
    $attempts = [];

    if ($configuredPath !== '') {
        $attempts[] = $configuredPath;
    }

    $attempts = array_merge($attempts, [
        __DIR__ . '/vendor/autoload.php',
        dirname(__DIR__) . '/vendor/autoload.php',
        __DIR__ . '/PHPMailer/vendor/autoload.php',
        __DIR__ . '/phpmailer/vendor/autoload.php',
        __DIR__ . '/library/php/classes/vendor/autoload.php',
        __DIR__ . '/library/php/classes/PHPMailer/vendor/autoload.php',
    ]);

    foreach (array_unique($attempts) as $path) {
        if (is_file($path) && is_readable($path)) {
            require_once $path;
            if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
                return ['found' => true, 'path' => $path, 'mode' => 'autoload'];
            }
        }
    }

    $sourceRoots = [
        __DIR__ . '/PHPMailer/src',
        __DIR__ . '/phpmailer/src',
        dirname(__DIR__) . '/library/php/classes/PHPMailer',
        __DIR__ . '/library/php/classes/PHPMailer',
        __DIR__ . '/library/php/classes/phpmailer/src',
    ];

    foreach ($sourceRoots as $root) {
        $exception = $root . '/Exception.php';
        $phpmailer = $root . '/PHPMailer.php';
        $smtp = $root . '/SMTP.php';

        if (is_file($exception) && is_file($phpmailer)) {
            require_once $exception;
            require_once $phpmailer;
            if (is_file($smtp)) {
                require_once $smtp;
            }
            if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
                return ['found' => true, 'path' => $root, 'mode' => 'source'];
            }
        }
    }

    return ['found' => false, 'path' => '', 'mode' => ''];
}

function createTestAttachment(int $bytes): string
{
    $path = tempnam(sys_get_temp_dir(), 'mailcheck_');
    if ($path === false) {
        throw new RuntimeException('Temporäre Testdatei konnte nicht erzeugt werden.');
    }

    $content = "Mailserver-Diagnose\n";
    $content .= "Erzeugt: " . date('c') . "\n";
    $content .= str_repeat('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ\n', max(1, intdiv($bytes, 37)));
    file_put_contents($path, substr($content, 0, $bytes));

    return $path;
}

function sendWithNativeMail(string $to, string $fromEmail, string $fromName): array
{
    $subject = 'Alfahosting Sendmail-Test via mail() ' . date('Y-m-d H:i:s');
    $boundary = '=_MailCheck_' . bin2hex(random_bytes(8));
    $attachmentContent = base64_encode("Testanhang der mail()-Diagnose\n" . date('c'));

    $headers = [
        'MIME-Version: 1.0',
        'From: ' . mb_encode_mimeheader($fromName, 'UTF-8') . ' <' . $fromEmail . '>',
        'Reply-To: ' . $fromEmail,
        'Content-Type: multipart/mixed; boundary="' . $boundary . '"',
    ];

    $body = "--{$boundary}\r\n";
    $body .= "Content-Type: text/html; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: quoted-printable\r\n\r\n";
    $body .= quoted_printable_encode('<h2>mail()-Test erfolgreich erzeugt</h2><p>Umlaute: äöü ÄÖÜ ß</p><p>Zeit: ' . h(date('c')) . '</p>') . "\r\n";
    $body .= "--{$boundary}\r\n";
    $body .= "Content-Type: text/plain; name=\"mail-test.txt\"\r\n";
    $body .= "Content-Transfer-Encoding: base64\r\n";
    $body .= "Content-Disposition: attachment; filename=\"mail-test.txt\"\r\n\r\n";
    $body .= chunk_split($attachmentContent) . "\r\n";
    $body .= "--{$boundary}--\r\n";

    $started = microtime(true);
    $ok = @mail($to, $subject, $body, implode("\r\n", $headers));

    return [
        'ok' => $ok,
        'duration' => microtime(true) - $started,
        'subject' => $subject,
        'error' => $ok ? '' : (error_get_last()['message'] ?? 'mail() gab false zurück.'),
    ];
}

function sendWithPhpMailer(string $to, string $fromEmail, string $fromName, string $transport, int $attachmentBytes): array
{
    $class = 'PHPMailer\\PHPMailer\\PHPMailer';
    /** @var PHPMailer\PHPMailer\PHPMailer $mailer */
    $mailer = new $class(true);

    if ($transport === 'sendmail') {
        $mailer->isSendmail();
    } elseif ($transport === 'mail') {
        $mailer->isMail();
    } else {
        throw new InvalidArgumentException('Unbekannter PHPMailer-Transport.');
    }

    $mailer->CharSet = 'UTF-8';
    $mailer->Encoding = 'base64';
    $mailer->setFrom($fromEmail, $fromName);
    $mailer->addReplyTo($fromEmail, $fromName);
    $mailer->addAddress($to);
    $mailer->Subject = 'Alfahosting PHPMailer-' . strtoupper($transport) . '-Test ' . date('Y-m-d H:i:s');
    $mailer->isHTML(true);
    $mailer->Body = '<h2>PHPMailer-Test</h2>'
        . '<p>Transport: <strong>' . h($transport) . '</strong></p>'
        . '<p>Umlaute: äöü ÄÖÜ ß</p>'
        . '<p>Serverzeit: ' . h(date('c')) . '</p>';
    $mailer->AltBody = "PHPMailer-Test\nTransport: {$transport}\nUmlaute: äöü ÄÖÜ ß\nServerzeit: " . date('c');

    $attachmentPath = createTestAttachment($attachmentBytes);
    $mailer->addAttachment($attachmentPath, 'phpmailer-testanhang.txt', 'base64', 'text/plain');

    $started = microtime(true);
    try {
        $ok = $mailer->send();
        return [
            'ok' => $ok,
            'duration' => microtime(true) - $started,
            'subject' => $mailer->Subject,
            'error' => $ok ? '' : $mailer->ErrorInfo,
        ];
    } finally {
        @unlink($attachmentPath);
    }
}

// Zugriff wurde bereits durch admin_guard.php geprüft.
$results = [];
$sendResults = [];

// -----------------------------------------------------------------------------
// 3. DIAGNOSE
// -----------------------------------------------------------------------------

addResult($results, 'Server', 'PHP-Version', version_compare(PHP_VERSION, '8.0.0', '>=') ? 'ok' : 'warn', PHP_VERSION);
addResult($results, 'Server', 'Betriebssystem', 'info', PHP_OS_FAMILY . ' · ' . php_uname());
addResult($results, 'Server', 'SAPI', 'info', PHP_SAPI);
addResult($results, 'Server', 'Hostname', 'info', gethostname() ?: '(nicht ermittelbar)');
addResult($results, 'Server', 'Server-Software', 'info', (string)($_SERVER['SERVER_SOFTWARE'] ?? '(nicht verfügbar)'));
addResult($results, 'Server', 'Zeit/Zeitzone', 'info', date('c') . ' · ' . date_default_timezone_get());

$disabledFunctions = array_filter(array_map('trim', explode(',', iniString('disable_functions'))));
$mailDisabled = in_array('mail', $disabledFunctions, true) || !function_exists('mail');
addResult($results, 'PHP-Mail', 'mail()-Funktion', $mailDisabled ? 'error' : 'ok', $mailDisabled ? 'Nicht verfügbar oder deaktiviert.' : 'Verfügbar');
addResult($results, 'PHP-Mail', 'sendmail_path', ini_get('sendmail_path') ? 'ok' : 'warn', iniString('sendmail_path'));
addResult($results, 'PHP-Mail', 'SMTP', 'info', iniString('SMTP'));
addResult($results, 'PHP-Mail', 'smtp_port', 'info', iniString('smtp_port'));
addResult($results, 'PHP-Mail', 'mail.add_x_header', 'info', iniString('mail.add_x_header'));
addResult($results, 'PHP-Mail', 'mail.log', 'info', iniString('mail.log'));
addResult($results, 'PHP-Mail', 'open_basedir', 'info', iniString('open_basedir'));
addResult($results, 'PHP-Mail', 'disable_functions', $disabledFunctions ? 'warn' : 'ok', $disabledFunctions ? implode(', ', $disabledFunctions) : '(keine)');

$sendmailPath = (string)ini_get('sendmail_path');
$sendmailExecutable = parseCommandExecutable($sendmailPath);
if ($sendmailExecutable === '') {
    addResult($results, 'Sendmail', 'Programm ermitteln', 'warn', 'Kein ausführbares Programm aus sendmail_path ableitbar. Auf Shared Hosting kann PHP dennoch intern korrekt konfiguriert sein.');
} elseif (str_contains($sendmailExecutable, '/')) {
    $exists = is_file($sendmailExecutable);
    addResult($results, 'Sendmail', 'Programm vorhanden', $exists ? 'ok' : 'warn', $sendmailExecutable . ' · vorhanden: ' . boolText($exists));
    if ($exists) {
        addResult($results, 'Sendmail', 'Programm ausführbar', is_executable($sendmailExecutable) ? 'ok' : 'warn', boolText(is_executable($sendmailExecutable)));
    }
} else {
    addResult($results, 'Sendmail', 'Programmname', 'info', $sendmailExecutable . ' (Auflösung über System-PATH; direkte Prüfung im Shared Hosting nicht zuverlässig möglich.)');
}

$logDirWritable = is_writable(__DIR__);
addResult($results, 'Dateisystem', 'Skriptverzeichnis beschreibbar', $logDirWritable ? 'ok' : 'warn', __DIR__);
if (is_file($logFile)) {
    addResult($results, 'Dateisystem', 'Logdatei beschreibbar', is_writable($logFile) ? 'ok' : 'warn', $logFile);
} else {
    addResult($results, 'Dateisystem', 'Logdatei anlegbar', $logDirWritable ? 'ok' : 'warn', $logFile);
}
addResult($results, 'Dateisystem', 'Temporärverzeichnis', is_writable(sys_get_temp_dir()) ? 'ok' : 'error', sys_get_temp_dir());

$extensions = ['mbstring', 'openssl', 'fileinfo', 'json'];
foreach ($extensions as $extension) {
    addResult($results, 'PHP-Erweiterungen', $extension, extension_loaded($extension) ? 'ok' : 'warn', extension_loaded($extension) ? 'geladen' : 'nicht geladen');
}

$phpMailer = findPhpMailer($phpMailerAutoload);
addResult(
    $results,
    'PHPMailer',
    'Bibliothek',
    $phpMailer['found'] ? 'ok' : 'error',
    $phpMailer['found'] ? 'Gefunden: ' . $phpMailer['path'] . ' (' . $phpMailer['mode'] . ')' : 'Nicht gefunden. PHPMailer oder Composer-Autoloader neben dem Skript bereitstellen.'
);

if ($phpMailer['found']) {
    $reflection = new ReflectionClass('PHPMailer\\PHPMailer\\PHPMailer');
    $version = defined('PHPMailer\\PHPMailer\\PHPMailer::VERSION')
        ? constant('PHPMailer\\PHPMailer\\PHPMailer::VERSION')
        : '(Version nicht ermittelbar)';
    addResult($results, 'PHPMailer', 'Version', 'info', (string)$version);
    addResult($results, 'PHPMailer', 'Quelldatei', 'info', (string)$reflection->getFileName());
}

$dnsFunctions = function_exists('dns_get_record');
addResult($results, 'DNS', 'dns_get_record()', $dnsFunctions ? 'ok' : 'warn', $dnsFunctions ? 'verfügbar' : 'nicht verfügbar');

// -----------------------------------------------------------------------------
// 4. TESTSENDUNGEN
// -----------------------------------------------------------------------------

$action = (string)($_POST['action'] ?? '');
$recipient = trim((string)($_POST['recipient'] ?? $defaultRecipient));
$fromEmail = trim((string)($_POST['from_email'] ?? $defaultFromEmail));
$fromName = trim((string)($_POST['from_name'] ?? $defaultFromName));

if ($action !== '') {
    if (!$allowSending) {
        $sendResults[] = ['name' => 'Versand', 'ok' => false, 'details' => 'Testsendungen sind in der Konfiguration deaktiviert.'];
    } elseif (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
        $sendResults[] = ['name' => 'Empfänger', 'ok' => false, 'details' => 'Bitte eine gültige Empfängeradresse eingeben.'];
    } elseif (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        $sendResults[] = ['name' => 'Absender', 'ok' => false, 'details' => 'Bitte eine gültige Absenderadresse der eigenen Domain eingeben.'];
    } else {
        try {
            if ($action === 'native_mail') {
                if ($mailDisabled) {
                    throw new RuntimeException('mail() ist nicht verfügbar.');
                }
                $result = sendWithNativeMail($recipient, $fromEmail, $fromName);
                $sendResults[] = [
                    'name' => 'PHP mail()',
                    'ok' => $result['ok'],
                    'details' => sprintf('%s · Dauer %.3f s · Betreff: %s%s', $result['ok'] ? 'Versandaufruf erfolgreich' : 'Versand fehlgeschlagen', $result['duration'], $result['subject'], $result['error'] ? ' · Fehler: ' . $result['error'] : ''),
                ];
                writeLog($logFile, 'mail(): ' . json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }

            if ($action === 'phpmailer_sendmail') {
                if (!$phpMailer['found']) {
                    throw new RuntimeException('PHPMailer wurde nicht gefunden.');
                }
                $result = sendWithPhpMailer($recipient, $fromEmail, $fromName, 'sendmail', $testAttachmentBytes);
                $sendResults[] = [
                    'name' => 'PHPMailer isSendmail()',
                    'ok' => $result['ok'],
                    'details' => sprintf('%s · Dauer %.3f s · Betreff: %s%s', $result['ok'] ? 'Versandaufruf erfolgreich' : 'Versand fehlgeschlagen', $result['duration'], $result['subject'], $result['error'] ? ' · Fehler: ' . $result['error'] : ''),
                ];
                writeLog($logFile, 'PHPMailer sendmail: ' . json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }

            if ($action === 'phpmailer_mail') {
                if (!$phpMailer['found']) {
                    throw new RuntimeException('PHPMailer wurde nicht gefunden.');
                }
                $result = sendWithPhpMailer($recipient, $fromEmail, $fromName, 'mail', $testAttachmentBytes);
                $sendResults[] = [
                    'name' => 'PHPMailer isMail()',
                    'ok' => $result['ok'],
                    'details' => sprintf('%s · Dauer %.3f s · Betreff: %s%s', $result['ok'] ? 'Versandaufruf erfolgreich' : 'Versand fehlgeschlagen', $result['duration'], $result['subject'], $result['error'] ? ' · Fehler: ' . $result['error'] : ''),
                ];
                writeLog($logFile, 'PHPMailer mail: ' . json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
        } catch (Throwable $e) {
            $sendResults[] = ['name' => 'Testsendung', 'ok' => false, 'details' => get_class($e) . ': ' . $e->getMessage()];
            writeLog($logFile, 'FEHLER: ' . get_class($e) . ': ' . $e->getMessage());
        }
    }
}

$okCount = count(array_filter($results, static fn(array $r): bool => $r['status'] === 'ok'));
$warnCount = count(array_filter($results, static fn(array $r): bool => $r['status'] === 'warn'));
$errorCount = count(array_filter($results, static fn(array $r): bool => $r['status'] === 'error'));
$scoreBase = max(1, $okCount + $warnCount + $errorCount);
$score = (int)round((($okCount + ($warnCount * 0.5)) / $scoreBase) * 100);

$grouped = [];
foreach ($results as $result) {
    $grouped[$result['group']][] = $result;
}
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Mailserver-Diagnose</title>
<style>
:root{--bg:#f3f6f9;--panel:#fff;--text:#1d2833;--muted:#607080;--line:#d7e0e8;--blue:#175b8e;--ok:#14723a;--warn:#9a6100;--error:#a42525;--info:#516474}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--text);font:15px/1.5 Arial,sans-serif}.wrap{max-width:1180px;margin:auto;padding:24px}.hero{background:linear-gradient(135deg,#173e5d,#2475ae);color:#fff;padding:26px;border-radius:14px}.hero h1{margin:0 0 8px}.hero p{margin:4px 0}.warning{margin:18px 0;padding:14px 18px;border-left:5px solid var(--warn);background:#fff7df;border-radius:8px}.errorbox{border-left-color:var(--error);background:#ffeded}.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:18px 0}.card,.panel{background:var(--panel);border:1px solid var(--line);border-radius:12px;box-shadow:0 3px 12px rgba(0,0,0,.05)}.card{padding:16px}.card strong{display:block;font-size:1.5rem;color:var(--blue)}.panel{margin:18px 0;overflow:hidden}.panel h2{margin:0;padding:15px 18px;background:#eaf3fa;border-bottom:1px solid var(--line);font-size:1.2rem}table{width:100%;border-collapse:collapse}th,td{padding:11px 12px;text-align:left;vertical-align:top;border-bottom:1px solid var(--line)}th{background:#f7f9fb}.badge{display:inline-block;padding:3px 8px;border-radius:999px;color:#fff;font-weight:bold;font-size:.8rem}.badge.ok{background:var(--ok)}.badge.warn{background:var(--warn)}.badge.error{background:var(--error)}.badge.info{background:var(--info)}form{padding:18px}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.field label{display:block;font-weight:bold;margin-bottom:5px}.field input{width:100%;padding:10px;border:1px solid var(--line);border-radius:7px}.buttons{display:flex;flex-wrap:wrap;gap:10px;margin-top:15px}button{padding:10px 14px;border:0;border-radius:7px;background:var(--blue);color:#fff;cursor:pointer}button.secondary{background:#596b79}code{background:#edf1f4;padding:2px 5px;border-radius:4px;overflow-wrap:anywhere}.send-result{padding:13px 16px;margin:10px 18px;border-radius:8px}.send-result.ok{background:#e9f7ee;border:1px solid #b9dfc7}.send-result.error{background:#ffeded;border:1px solid #edbbbb}.footer{color:var(--muted);text-align:center;margin:24px 0}@media(max-width:720px){.wrap{padding:10px}.grid{grid-template-columns:1fr}table,tbody,tr,td{display:block}thead{display:none}tr{border-bottom:2px solid var(--line)}td{border:0}}
</style>
</head>
<body>
<div class="wrap">
    <section class="hero">
        <h1>Mailserver-Diagnose</h1>
        <p>PHP · Sendmail · PHPMailer · HTML · UTF-8 · Testanhang</p>
        <p>Erzeugt: <?= h(date('d.m.Y H:i:s T')) ?></p>
    </section>
    <div class="warning"><strong>Administratorbereich:</strong> Anmeldung und Rollenprüfung erfolgreich. <a href="logout.php">Abmelden</a></div>

    <div class="cards">
        <div class="card"><strong><?= $score ?> %</strong>Diagnosewert</div>
        <div class="card"><strong><?= $okCount ?></strong>OK</div>
        <div class="card"><strong><?= $warnCount ?></strong>Hinweise</div>
        <div class="card"><strong><?= $errorCount ?></strong>Fehler</div>
        <div class="card"><strong><?= h((string)ini_get('memory_limit')) ?></strong>Memory-Limit</div>
        <div class="card"><strong><?= h(number_format(memory_get_peak_usage(true) / 1048576, 2, ',', '.')) ?> MB</strong>Peak Memory</div>
    </div>

    <?php foreach ($grouped as $group => $groupResults): ?>
        <section class="panel">
            <h2><?= h($group) ?></h2>
            <table>
                <thead><tr><th>Status</th><th>Prüfung</th><th>Ergebnis</th></tr></thead>
                <tbody>
                <?php foreach ($groupResults as $result): ?>
                    <tr>
                        <td><span class="badge <?= h(statusClass($result['status'])) ?>"><?= h(strtoupper($result['status'])) ?></span></td>
                        <td><?= h($result['test']) ?></td>
                        <td><?= h($result['details']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    <?php endforeach; ?>

    <section class="panel">
        <h2>Kontrollierte Testsendungen</h2>
        <form method="post" autocomplete="off">
            <div class="grid">
                <div class="field">
                    <label for="recipient">Empfängeradresse</label>
                    <input id="recipient" name="recipient" type="email" required value="<?= h($recipient) ?>" placeholder="ihre-adresse@example.org">
                </div>
                <div class="field">
                    <label for="from_email">Absenderadresse der eigenen Domain</label>
                    <input id="from_email" name="from_email" type="email" required value="<?= h($fromEmail) ?>" placeholder="noreply@ihre-domain.de">
                </div>
                <div class="field">
                    <label for="from_name">Absendername</label>
                    <input id="from_name" name="from_name" type="text" required value="<?= h($fromName) ?>">
                </div>
                <div class="field">
                    <label>Zugriff</label>
                    <input type="text" readonly value="<?= $authorized ? 'Token gültig' : 'Token fehlt oder ist ungültig' ?>">
                </div>
            </div>
            <div class="buttons">
                <button type="submit" name="action" value="phpmailer_sendmail">PHPMailer isSendmail() testen</button>
                <button type="submit" name="action" value="phpmailer_mail" class="secondary">PHPMailer isMail() testen</button>
                <button type="submit" name="action" value="native_mail" class="secondary">PHP mail() testen</button>
            </div>
        </form>

        <?php foreach ($sendResults as $sendResult): ?>
            <div class="send-result <?= $sendResult['ok'] ? 'ok' : 'error' ?>">
                <strong><?= h($sendResult['name']) ?>:</strong>
                <?= h($sendResult['details']) ?>
            </div>
        <?php endforeach; ?>
    </section>

    <section class="panel">
        <h2>Auswertungshinweise</h2>
        <table>
            <tbody>
                <tr><td><strong>Versandaufruf erfolgreich</strong></td><td>Dies bestätigt, dass PHP beziehungsweise PHPMailer die Nachricht an das lokale Mailsystem übergeben konnte. Die tatsächliche Zustellung muss im Zielpostfach und gegebenenfalls anhand der Mailheader geprüft werden.</td></tr>
                <tr><td><strong>Absender</strong></td><td>Verwenden Sie beim Hosting möglichst eine existierende Adresse Ihrer eigenen Domain. Fremde oder erfundene Absender können durch SPF-/DMARC-Regeln abgewiesen werden.</td></tr>
                <tr><td><strong>PHPMailer isSendmail()</strong></td><td>Dies ist der wichtigste Test für die geplante InformUser-Produktivumgebung.</td></tr>
                <tr><td><strong>PHPMailer isMail()</strong></td><td>Dieser Vergleichstest verwendet PHPMailer weiterhin, delegiert aber an PHP <code>mail()</code>.</td></tr>
                <tr><td><strong>Logdatei</strong></td><td>Versandergebnisse werden, sofern das Verzeichnis beschreibbar ist, in <code><?= h(basename($logFile)) ?></code> protokolliert. Zugangsdaten werden nicht gespeichert.</td></tr>
            </tbody>
        </table>
    </section>

    <div class="footer">Nach Abschluss: Testergebnisse sichern und <strong>check_mail_server.php</strong> sowie die Logdatei vom öffentlichen Server entfernen.</div>
</div>
</body>
</html>
