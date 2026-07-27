<?php
declare(strict_types=1);

return [
    'driver' => 'sendmail',
    'environment' => 'produce',
    'sendmail_command' => '/usr/sbin/sendmail -bs',
    'mailpit_web_url' => '',
    'from_fallback_email' => 'noreply@easyit-leipzig.de',
    'from_fallback_name' => 'easyIT Leipzig',
    'log_file' => dirname(__DIR__, 3) . '/logs/mail.log',
];
