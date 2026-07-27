<?php
declare(strict_types=1);

return [
    'environment' => 'produce',
    'debug' => false,
    'db' => [
        'dsn' => 'mysql:host=127.0.0.1;port=3306;dbname=h135683_easyit_nachhilfe;charset=utf8mb4',
        'user' => 'web411',
        'password' => '9km0m7aE',
    ],
    'test_user_id' => 1,
    'mail_log' => dirname(__DIR__, 3) . '/logs/mail.log',
];
