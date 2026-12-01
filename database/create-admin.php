<?php

declare(strict_types=1);

use App\Core\Database;
use App\Models\User;
use App\Services\UserProvisioningService;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must run from the command line.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/bootstrap/app.php';

if (($config['database']['database'] ?? null) !== 'lifedesk') {
    throw new RuntimeException('Administrator provisioning is restricted to lifedesk.');
}

$database = Database::connection($config['database']);

if ($database->query('SELECT DATABASE()')->fetchColumn() !== 'lifedesk') {
    throw new RuntimeException('Connected database is not lifedesk.');
}

if ($database->query("SHOW TABLES LIKE 'users'")->fetchColumn() === false) {
    throw new RuntimeException('Run php database/migrate.php before creating an administrator.');
}

$name = trim((string) readline('Administrator name: '));
$email = strtolower(trim((string) readline('Administrator email: ')));

if ($name === '' || strlen($name) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    throw new RuntimeException('Provide a name up to 120 characters and a valid email address.');
}

$password = promptPassword('Administrator password: ');
$confirmation = promptPassword('Confirm password: ');

if (strlen($password) < 12 || !hash_equals($password, $confirmation)) {
    throw new RuntimeException('Passwords must match and contain at least 12 characters.');
}

$users = new User($database);

if ($users->findByEmail($email) !== null) {
    throw new RuntimeException('A user with that email already exists.');
}

$provisioning = new UserProvisioningService($users);
$provisioning->createActiveAdministrator($name, $email, $password);
fwrite(STDOUT, "Administrator created.\n");

function promptPassword(string $prompt): string
{
    if (PHP_OS_FAMILY !== 'Windows') {
        $terminalSettings = trim(runStty(['-g']));

        if ($terminalSettings === '') {
            throw new RuntimeException('Unable to collect the administrator password securely.');
        }

        $terminal = fopen('/dev/tty', 'r');

        if ($terminal === false) {
            throw new RuntimeException('Unable to collect the administrator password securely.');
        }

        try {
            runStty(['-echo']);
            fwrite(STDOUT, $prompt);
            $password = fgets($terminal);
            fwrite(STDOUT, PHP_EOL);

            if ($password === false) {
                throw new RuntimeException('Unable to collect the administrator password.');
            }

            return rtrim($password, "\r\n");
        } finally {
            try {
                runStty([$terminalSettings]);
            } finally {
                fclose($terminal);
            }
        }
    }

    $command = sprintf(
        '$password = Read-Host %s -AsSecureString; $pointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($password); try { [Runtime.InteropServices.Marshal]::PtrToStringBSTR($pointer) } finally { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer) }',
        escapeshellarg($prompt)
    );
    $process = proc_open(
        ['powershell.exe', '-NoProfile', '-Command', $command],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );

    if (!is_resource($process)) {
        throw new RuntimeException('Unable to collect the administrator password.');
    }

    $password = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    if (proc_close($process) !== 0) {
        throw new RuntimeException('Unable to collect the administrator password: ' . trim($error));
    }

    return rtrim($password, "\r\n");
}

function runStty(array $arguments): string
{
    $process = proc_open(
        array_merge(['stty'], $arguments),
        [
            0 => ['file', '/dev/tty', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes
    );

    if (!is_resource($process)) {
        throw new RuntimeException('Unable to access the terminal for secure password input.');
    }

    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    if (proc_close($process) !== 0) {
        throw new RuntimeException(
            'Unable to access the terminal for secure password input: ' . trim($error)
        );
    }

    return $output;
}
