<?php
declare(strict_types=1);

return [
    'driver' => 'sendmail',
    'environment' => 'develop',
    'sendmail_command' => 'D:\\xampp\\mailpit\\mailpit.exe sendmail -S 127.0.0.1:1025',
    'mailpit_web_url' => 'http://localhost:8025',
    'from_fallback_email' => 'noreply@easyit-leipzig.local',
    'from_fallback_name' => 'easyIT Leipzig Entwicklungsumgebung',
    'log_file' => dirname(__DIR__, 3) . '/logs/mail.log',
];
