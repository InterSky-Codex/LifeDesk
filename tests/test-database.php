<?php

declare(strict_types=1);

$config = require __DIR__ . '/bootstrap.php';

try {
    $pdo = connectToTestingDatabase($config);

    $statement = $pdo->query(
        'SELECT DATABASE() AS database_name,
                VERSION() AS mysql_version,
                NOW() AS server_time'
    );

    $result = $statement->fetch();

    echo "TEST DATABASE CONNECTION SUCCESSFUL\n";
    echo "Database : {$result['database_name']}\n";
    echo "MySQL    : {$result['mysql_version']}\n";
    echo "Time     : {$result['server_time']}\n";

} catch (Throwable $exception) {
    echo "DATABASE CONNECTION FAILED\n";
    echo $exception->getMessage() . "\n";

    exit(1);
}