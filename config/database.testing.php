<?php

declare(strict_types=1);

if (($_ENV['APP_ENV'] ?? null) !== 'testing') {
    throw new RuntimeException('Testing database configuration requires APP_ENV=testing.');
}

$requiredVariables = [
    'DB_CONNECTION',
    'DB_HOST',
    'DB_PORT',
    'DB_DATABASE',
    'DB_USERNAME',
    'DB_PASSWORD',
    'DB_CHARSET',
];

foreach ($requiredVariables as $variable) {
    if (!array_key_exists($variable, $_ENV)) {
        throw new RuntimeException("Testing database configuration requires {$variable}.");
    }
}

if ($_ENV['DB_DATABASE'] === 'lifedesk') {
    throw new RuntimeException('The development database is forbidden for testing.');
}

if ($_ENV['DB_DATABASE'] !== 'lifedesk_testing') {
    throw new RuntimeException('Testing database must be named lifedesk_testing.');
}

if ($_ENV['DB_CONNECTION'] !== 'mysql') {
    throw new RuntimeException('Testing database must use the mysql driver.');
}

foreach (['DB_HOST', 'DB_PORT', 'DB_USERNAME', 'DB_CHARSET'] as $variable) {
    if (!is_string($_ENV[$variable]) || $_ENV[$variable] === '') {
        throw new RuntimeException("Testing database configuration has an invalid {$variable}.");
    }
}

if ($_ENV['DB_HOST'] !== '127.0.0.1') {
    throw new RuntimeException('Testing database host must be the local loopback address 127.0.0.1.');
}

if (!ctype_digit($_ENV['DB_PORT'])) {
    throw new RuntimeException('Testing database port must be numeric.');
}

return [
    'driver' => $_ENV['DB_CONNECTION'],
    'host' => $_ENV['DB_HOST'],
    'port' => $_ENV['DB_PORT'],
    'database' => $_ENV['DB_DATABASE'],
    'username' => $_ENV['DB_USERNAME'],
    'password' => $_ENV['DB_PASSWORD'],
    'charset' => $_ENV['DB_CHARSET'],
];
