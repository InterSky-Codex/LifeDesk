<?php

declare(strict_types=1);

$schema = [
    'users' => [
        'table' => ['type' => 'BASE TABLE', 'engine' => 'InnoDB', 'collation' => 'utf8mb4_0900_ai_ci'],
        'columns' => [
            'id' => ['position' => 1, 'type' => 'bigint unsigned', 'nullable' => 'NO', 'default' => null, 'extra' => 'auto_increment'],
            'name' => ['position' => 2, 'type' => 'varchar(120)', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'email' => ['position' => 3, 'type' => 'varchar(254)', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'password_hash' => ['position' => 4, 'type' => 'varchar(255)', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'role' => ['position' => 5, 'type' => "enum('administrator','regular_user')", 'nullable' => 'NO', 'default' => 'regular_user', 'extra' => ''],
            'status' => ['position' => 6, 'type' => "enum('active','inactive')", 'nullable' => 'NO', 'default' => 'active', 'extra' => ''],
            'created_at' => ['position' => 7, 'type' => 'timestamp', 'nullable' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'DEFAULT_GENERATED'],
            'updated_at' => ['position' => 8, 'type' => 'timestamp', 'nullable' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'DEFAULT_GENERATED on update CURRENT_TIMESTAMP'],
        ],
        'indexes' => [
            'PRIMARY' => ['unique' => true, 'type' => 'BTREE', 'columns' => [['name' => 'id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A']]],
            'users_email_unique' => ['unique' => true, 'type' => 'BTREE', 'columns' => [['name' => 'email', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A']]],
            'users_status_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [['name' => 'status', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A']]],
        ],
        'constraints' => [
            'PRIMARY' => ['type' => 'PRIMARY KEY', 'columns' => ['id']],
            'users_email_unique' => ['type' => 'UNIQUE', 'columns' => ['email']],
        ],
        'foreign_keys' => [],
        'checks' => [],
    ],
];

return [
    'name' => '20261126_001_create_users',
    'schema' => $schema,
    'up' => static function (PDO $database): void {
        $database->exec(
            "CREATE TABLE users (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                name VARCHAR(120) NOT NULL,
                email VARCHAR(254) NOT NULL,
                password_hash VARCHAR(255) NOT NULL,
                role ENUM('administrator', 'regular_user') NOT NULL DEFAULT 'regular_user',
                status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY users_email_unique (email),
                KEY users_status_index (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    },
];
