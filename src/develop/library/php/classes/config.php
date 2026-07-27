<?php
declare(strict_types=1);

return [
    'environment' => 'develop',
    'debug' => true,
    'db' => [
        'dsn' => 'mysql:host=127.0.0.1;port=3306;dbname=easyit_leipzig;charset=utf8mb4',
        'user' => 'root',
        'password' => '',
    ],
    'test_user_id' => 1,
    'mail_log' => dirname(__DIR__, 3) . '/logs/mail.log',
];
