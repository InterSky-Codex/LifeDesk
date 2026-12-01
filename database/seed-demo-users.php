<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Not found.');
}

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\Database;

$config = require dirname(__DIR__) . '/bootstrap/app.php';
$applicationEnvironment = requiredEnvironmentValue('APP_ENV');

if ($applicationEnvironment !== 'local' || $config['app']['env'] !== $applicationEnvironment) {
    throw new RuntimeException('Demo seeding requires an explicit local application environment.');
}

if (getenv('LIFEDESK_SEED_DEMO_USERS') !== '1') {
    throw new RuntimeException('Set LIFEDESK_SEED_DEMO_USERS=1 explicitly to authorize demo seeding.');
}

if (requiredEnvironmentValue('LIFEDESK_SEED_DEMO_USERS') !== '1') {
    throw new RuntimeException('Demo seeding authorization is conflicting or invalid.');
}

$databaseEnvironment = [
    'DB_CONNECTION' => 'driver',
    'DB_HOST' => 'host',
    'DB_PORT' => 'port',
    'DB_DATABASE' => 'database',
    'DB_USERNAME' => 'username',
    'DB_PASSWORD' => 'password',
    'DB_CHARSET' => 'charset',
];

foreach ($databaseEnvironment as $environmentVariable => $configKey) {
    $environmentValue = requiredEnvironmentValue(
        $environmentVariable,
        $environmentVariable === 'DB_PASSWORD'
    );

    if ($config['database'][$configKey] !== $environmentValue) {
        throw new RuntimeException(
            "Demo seeding configuration does not match {$environmentVariable}."
        );
    }
}

if ($config['database']['database'] !== 'lifedesk') {
    throw new RuntimeException('Demo seeding is restricted to the lifedesk database.');
}

$accounts = [
    ['LifeDesk Administrator', 'admin@lifedesk.local', 'administrator'],
    ['Regular User 1', 'user1@lifedesk.local', 'regular_user'],
    ['Regular User 2', 'user2@lifedesk.local', 'regular_user'],
    ['Regular User 3', 'user3@lifedesk.local', 'regular_user'],
    ['Regular User 4', 'user4@lifedesk.local', 'regular_user'],
];

function generatePassword(): string
{
    return rtrim(
        strtr(base64_encode(random_bytes(18)), '+/', '-_'),
        '='
    );
}

$pdo = Database::connection($config['database']);
$database = $pdo->query('SELECT DATABASE()')->fetchColumn();

if ($database !== 'lifedesk') {
    throw new RuntimeException('Connected database is not lifedesk.');
}

$stmt = $pdo->prepare(
    'INSERT INTO users (name, email, password_hash, role, status)
     VALUES (:name, :email, :password_hash, :role, :status)'
);

$pdo->beginTransaction();

try {
    $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($count !== 0) {
        throw new RuntimeException(
            "Aborted: users table already contains {$count} account(s)."
        );
    }

    foreach ($accounts as [$name, $email, $role]) {
        $passwordHash = password_hash(generatePassword(), PASSWORD_DEFAULT);
        if (!is_string($passwordHash) || $passwordHash === '') {
            throw new RuntimeException('Unable to hash a demo account password.');
        }

        $stmt->execute([
            'name' => $name,
            'email' => $email,
            'password_hash' => $passwordHash,
            'role' => $role,
            'status' => 'active',
        ]);
    }

    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    throw $exception;
}

echo "Demo accounts seeded successfully.\n";

function requiredEnvironmentValue(string $name, bool $allowEmpty = false): string
{
    $values = [];

    foreach ([$_ENV, $_SERVER] as $environment) {
        if (array_key_exists($name, $environment)) {
            $values[] = $environment[$name];
        }
    }

    $processValue = getenv($name);
    if ($processValue !== false) {
        $values[] = $processValue;
    }

    if ($values === []) {
        throw new RuntimeException("Demo seeding requires explicit {$name} configuration.");
    }

    foreach ($values as $value) {
        if (!is_string($value) || (!$allowEmpty && $value === '')) {
            throw new RuntimeException("Demo seeding has invalid {$name} configuration.");
        }
    }

    if (count(array_unique($values)) !== 1) {
        throw new RuntimeException("Demo seeding has conflicting {$name} configuration.");
    }

    return $values[0];
}
