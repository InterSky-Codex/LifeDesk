<?php

declare(strict_types=1);

use App\Core\Database;
use Dotenv\Dotenv;

$projectRoot = dirname(__DIR__);
require $projectRoot . '/vendor/autoload.php';

Dotenv::createImmutable($projectRoot, '.env.testing')->load();

if (($_ENV['APP_ENV'] ?? null) !== 'testing') {
    throw new RuntimeException('Tests require APP_ENV=testing in .env.testing.');
}

if (($_ENV['DB_DATABASE'] ?? null) === 'lifedesk') {
    throw new RuntimeException('Tests are forbidden from using the development database.');
}

if (($_ENV['DB_DATABASE'] ?? null) !== 'lifedesk_testing') {
    throw new RuntimeException('Tests require DB_DATABASE=lifedesk_testing.');
}

$config = require $projectRoot . '/bootstrap/app.php';
if ($config['app']['env'] !== 'testing' || $config['database']['database'] !== 'lifedesk_testing') {
    throw new RuntimeException('Testing bootstrap resolved an unexpected database target.');
}

/**
 * Open and verify the isolated database before a test can issue any DML.
 */
function connectToTestingDatabase(array $config): \PDO
{
    if (($config['app']['env'] ?? null) !== 'testing'
        || ($config['database']['database'] ?? null) !== 'lifedesk_testing') {
        throw new RuntimeException('Test database configuration is not isolated.');
    }

    $database = Database::connection($config['database']);
    if ($database->query('SELECT DATABASE()')->fetchColumn() !== 'lifedesk_testing') {
        throw new RuntimeException('Connected database is not lifedesk_testing.');
    }

    return $database;
}

return $config;
