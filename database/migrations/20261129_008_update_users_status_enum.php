<?php

declare(strict_types=1);

$previousMigration = require __DIR__ . '/20261126_001_create_users.php';
$beforeSchema = $previousMigration['schema'];
$schema = $beforeSchema;

$schema['users']['columns']['status']['type'] = "enum('pending','active','rejected','inactive')";
$schema['users']['columns']['status']['default'] = 'active';

return [
    'name' => '20261129_008_update_users_status_enum',
    'before_schema' => $beforeSchema,
    'schema' => $schema,
    'up' => static function (PDO $database): void {
        $database->exec(
            "ALTER TABLE users
             MODIFY COLUMN status ENUM('pending', 'active', 'rejected', 'inactive') NOT NULL DEFAULT 'active'"
        );
    },
];
