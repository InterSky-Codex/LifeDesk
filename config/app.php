<?php

return [
    'name' => $_ENV['APP_NAME'] ?? 'LifeDesk',
    'env' => $_ENV['APP_ENV'] ?? 'local',
    'debug' => filter_var(
        $_ENV['APP_DEBUG'] ?? false,
        FILTER_VALIDATE_BOOLEAN
    ),
    'url' => $_ENV['APP_URL'] ?? 'http://localhost',
    'timezone' => 'Asia/Jakarta',
    'session' => [
        'name' => 'lifedesk_session',
        'lifetime' => 0,
        'path' => '/',
        'secure' => ($_ENV['APP_ENV'] ?? null) !== 'local'
            || str_starts_with($_ENV['APP_URL'] ?? 'http://localhost', 'https://'),
        'httponly' => true,
        'samesite' => 'Lax',
    ],
];
