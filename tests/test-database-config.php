<?php

declare(strict_types=1);

use App\Core\Database;
use App\Database\MigrationTarget;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectDatabaseConfig(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function loadTestingDatabaseConfig(array $environment): array
{
    $previousEnvironment = $_ENV;
    $_ENV = $environment;

    try {
        return require dirname(__DIR__) . '/config/database.testing.php';
    } finally {
        $_ENV = $previousEnvironment;
    }
}

$environment = [
    'APP_ENV' => 'testing',
    'DB_CONNECTION' => 'mysql',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '3306',
    'DB_DATABASE' => 'lifedesk_testing',
    'DB_USERNAME' => 'lifedesk_test',
    'DB_PASSWORD' => 'not-used-by-this-configuration-test',
    'DB_CHARSET' => 'utf8mb4',
];

$config = loadTestingDatabaseConfig($environment);
expectDatabaseConfig($config['database'] === 'lifedesk_testing', 'Testing database configuration did not accept lifedesk_testing.');

$rejectedNonLoopbackHost = false;
try {
    loadTestingDatabaseConfig([...$environment, 'DB_HOST' => '192.0.2.10']);
} catch (RuntimeException $exception) {
    $rejectedNonLoopbackHost = $exception->getMessage()
        === 'Testing database host must be the local loopback address 127.0.0.1.';
}
expectDatabaseConfig($rejectedNonLoopbackHost, 'Testing database configuration accepted a non-loopback host.');

$rejectedDevelopmentDatabase = false;
try {
    loadTestingDatabaseConfig([...$environment, 'DB_DATABASE' => 'lifedesk']);
} catch (RuntimeException $exception) {
    $rejectedDevelopmentDatabase = $exception->getMessage() === 'The development database is forbidden for testing.';
}
expectDatabaseConfig($rejectedDevelopmentDatabase, 'Testing database configuration accepted lifedesk.');

$rejectedEmptyDatabase = false;
try {
    loadTestingDatabaseConfig([...$environment, 'DB_DATABASE' => '']);
} catch (RuntimeException $exception) {
    $rejectedEmptyDatabase = $exception->getMessage() === 'Testing database must be named lifedesk_testing.';
}
expectDatabaseConfig($rejectedEmptyDatabase, 'Testing database configuration accepted an empty database name.');

$rejectedMissingAppEnvironment = false;
try {
    loadTestingDatabaseConfig([...$environment, 'APP_ENV' => 'local']);
} catch (RuntimeException $exception) {
    $rejectedMissingAppEnvironment = $exception->getMessage()
        === 'Testing database configuration requires APP_ENV=testing.';
}
expectDatabaseConfig($rejectedMissingAppEnvironment, 'Testing database configuration accepted a non-testing environment.');

$testingMigrationTarget = MigrationTarget::resolve('testing', 'lifedesk_testing', false);
expectDatabaseConfig($testingMigrationTarget === 'lifedesk_testing', 'Testing migration target was not accepted.');

$rejectedDevelopmentMigrationByDefault = false;
try {
    MigrationTarget::resolve('local', 'lifedesk', false);
} catch (RuntimeException) {
    $rejectedDevelopmentMigrationByDefault = true;
}
expectDatabaseConfig($rejectedDevelopmentMigrationByDefault, 'Development migration was not blocked without explicit opt-in.');

$developmentMigrationTarget = MigrationTarget::resolve('local', 'lifedesk', true);
expectDatabaseConfig($developmentMigrationTarget === 'lifedesk', 'Explicitly approved local migration target was rejected.');

$rejectedTestingMigrationToDevelopment = false;
try {
    MigrationTarget::resolve('testing', 'lifedesk', true);
} catch (RuntimeException) {
    $rejectedTestingMigrationToDevelopment = true;
}
expectDatabaseConfig($rejectedTestingMigrationToDevelopment, 'Testing migration accepted the development database.');

$previousEnvironment = $_ENV;
$_ENV = ['APP_ENV' => 'testing'];
try {
    $rejectedBeforeConnection = false;
    try {
        Database::connection(['database' => 'lifedesk']);
    } catch (RuntimeException $exception) {
        $rejectedBeforeConnection = $exception->getMessage()
            === 'Testing environment may connect only to the isolated testing database.';
    }
    expectDatabaseConfig($rejectedBeforeConnection, 'Database::connection did not reject lifedesk before connecting.');

    $rejectedRemoteHostBeforeConnection = false;
    try {
        Database::connection(['database' => 'lifedesk_testing', 'host' => '192.0.2.10']);
    } catch (RuntimeException $exception) {
        $rejectedRemoteHostBeforeConnection = $exception->getMessage()
            === 'Testing environment may connect only to the local database host.';
    }
    expectDatabaseConfig($rejectedRemoteHostBeforeConnection, 'Database::connection did not reject a remote test host before connecting.');
} finally {
    $_ENV = $previousEnvironment;
}

$previousEnvironment = $_ENV;
$_ENV = ['APP_ENV' => 'local'];
try {
    $rejectedOutsideTesting = false;
    try {
        Database::connection(['database' => 'lifedesk_testing']);
    } catch (RuntimeException $exception) {
        $rejectedOutsideTesting = $exception->getMessage()
            === 'The isolated testing database requires the testing environment.';
    }
    expectDatabaseConfig($rejectedOutsideTesting, 'Database::connection allowed lifedesk_testing outside the testing environment.');
} finally {
    $_ENV = $previousEnvironment;
}

fwrite(STDOUT, "Database configuration isolation tests passed.\n");
