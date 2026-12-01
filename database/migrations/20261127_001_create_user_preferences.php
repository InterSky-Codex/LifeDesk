<?php

declare(strict_types=1);

$schema = [
    'user_preferences' => [
        'table' => ['type' => 'BASE TABLE', 'engine' => 'InnoDB', 'collation' => 'utf8mb4_0900_ai_ci'],
        'columns' => [
            'user_id' => ['position' => 1, 'type' => 'bigint unsigned', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'theme' => ['position' => 2, 'type' => "enum('system','light','dark')", 'nullable' => 'NO', 'default' => 'system', 'extra' => ''],
            'timezone' => ['position' => 3, 'type' => 'varchar(64)', 'nullable' => 'NO', 'default' => 'Asia/Jakarta', 'extra' => ''],
            'date_format' => ['position' => 4, 'type' => "enum('dmy','mdy','iso')", 'nullable' => 'NO', 'default' => 'dmy', 'extra' => ''],
            'time_format' => ['position' => 5, 'type' => "enum('12h','24h')", 'nullable' => 'NO', 'default' => '24h', 'extra' => ''],
            'landing_page' => ['position' => 6, 'type' => "enum('dashboard','tasks')", 'nullable' => 'NO', 'default' => 'dashboard', 'extra' => ''],
        ],
        'indexes' => [
            'PRIMARY' => ['unique' => true, 'type' => 'BTREE', 'columns' => [['name' => 'user_id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A']]],
        ],
        'constraints' => [
            'PRIMARY' => ['type' => 'PRIMARY KEY', 'columns' => ['user_id']],
            'user_preferences_user_fk' => ['type' => 'FOREIGN KEY', 'columns' => ['user_id']],
        ],
        'foreign_keys' => [
            'user_preferences_user_fk' => [
                'on_update' => 'RESTRICT',
                'on_delete' => 'CASCADE',
                'columns' => [[
                    'local_column' => 'user_id',
                    'sequence' => 1,
                    'referenced_table' => 'users',
                    'referenced_column' => 'id',
                ]],
            ],
        ],
        'checks' => [],
    ],
];

return [
    'name' => '20261127_001_create_user_preferences',
    'schema' => $schema,
    'up' => static function (PDO $database): void {
        $database->exec(
            "CREATE TABLE user_preferences (
                user_id BIGINT UNSIGNED NOT NULL,
                theme ENUM('system', 'light', 'dark') NOT NULL DEFAULT 'system',
                timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Jakarta',
                date_format ENUM('dmy', 'mdy', 'iso') NOT NULL DEFAULT 'dmy',
                time_format ENUM('12h', '24h') NOT NULL DEFAULT '24h',
                landing_page ENUM('dashboard', 'tasks') NOT NULL DEFAULT 'dashboard',
                PRIMARY KEY (user_id),
                CONSTRAINT user_preferences_user_fk FOREIGN KEY (user_id) REFERENCES users (id)
                    ON DELETE CASCADE ON UPDATE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    },
];
