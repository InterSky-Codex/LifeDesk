<?php

declare(strict_types=1);

$schema = [
    'notes' => [
        'table' => ['type' => 'BASE TABLE', 'engine' => 'InnoDB', 'collation' => 'utf8mb4_0900_ai_ci'],
        'columns' => [
            'id' => ['position' => 1, 'type' => 'bigint unsigned', 'nullable' => 'NO', 'default' => null, 'extra' => 'auto_increment'],
            'user_id' => ['position' => 2, 'type' => 'bigint unsigned', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'title' => ['position' => 3, 'type' => 'varchar(180)', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'body' => ['position' => 4, 'type' => 'mediumtext', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'category' => ['position' => 5, 'type' => 'varchar(80)', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
            'is_pinned' => ['position' => 6, 'type' => 'tinyint(1)', 'nullable' => 'NO', 'default' => '0', 'extra' => ''],
            'created_at' => ['position' => 7, 'type' => 'timestamp', 'nullable' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'DEFAULT_GENERATED'],
            'updated_at' => ['position' => 8, 'type' => 'timestamp', 'nullable' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'DEFAULT_GENERATED on update CURRENT_TIMESTAMP'],
        ],
        'indexes' => [
            'PRIMARY' => ['unique' => true, 'type' => 'BTREE', 'columns' => [['name' => 'id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A']]],
            'notes_user_updated_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [
                ['name' => 'user_id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'updated_at', 'sequence' => 2, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'id', 'sequence' => 3, 'sub_part' => null, 'collation' => 'A'],
            ]],
            'notes_user_created_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [
                ['name' => 'user_id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'created_at', 'sequence' => 2, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'id', 'sequence' => 3, 'sub_part' => null, 'collation' => 'A'],
            ]],
            'notes_user_category_updated_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [
                ['name' => 'user_id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'category', 'sequence' => 2, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'updated_at', 'sequence' => 3, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'id', 'sequence' => 4, 'sub_part' => null, 'collation' => 'A'],
            ]],
        ],
        'constraints' => [
            'PRIMARY' => ['type' => 'PRIMARY KEY', 'columns' => ['id']],
            'notes_user_fk' => ['type' => 'FOREIGN KEY', 'columns' => ['user_id']],
        ],
        'foreign_keys' => [
            'notes_user_fk' => [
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
    'name' => '20261127_003_create_notes',
    'schema' => $schema,
    'up' => static function (PDO $database): void {
        $database->exec(
            "CREATE TABLE notes (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id BIGINT UNSIGNED NOT NULL,
                title VARCHAR(180) NOT NULL,
                body MEDIUMTEXT NOT NULL,
                category VARCHAR(80) NULL,
                is_pinned TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY notes_user_updated_index (user_id, updated_at, id),
                KEY notes_user_created_index (user_id, created_at, id),
                KEY notes_user_category_updated_index (user_id, category, updated_at, id),
                CONSTRAINT notes_user_fk FOREIGN KEY (user_id) REFERENCES users (id)
                    ON DELETE CASCADE ON UPDATE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    },
];
