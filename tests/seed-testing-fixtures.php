<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must run from the command line.\n");
    exit(1);
}

$config = require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/fixtures.php';

$database = connectToTestingDatabase($config);
resetTestingDatabaseFixtures($database);

$userCount = (int) $database->query('SELECT COUNT(*) FROM users')->fetchColumn();
$taskCount = (int) $database->query('SELECT COUNT(*) FROM tasks')->fetchColumn();
fwrite(STDOUT, "Seeded lifedesk_testing fixtures: {$userCount} users, {$taskCount} task(s).\n");
