<?php

declare(strict_types=1);

$schema = [
    'tasks' => [
        'table' => ['type' => 'BASE TABLE', 'engine' => 'InnoDB', 'collation' => 'utf8mb4_0900_ai_ci'],
        'columns' => [
            'id' => ['position' => 1, 'type' => 'bigint unsigned', 'nullable' => 'NO', 'default' => null, 'extra' => 'auto_increment'],
            'user_id' => ['position' => 2, 'type' => 'bigint unsigned', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'title' => ['position' => 3, 'type' => 'varchar(180)', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'description' => ['position' => 4, 'type' => 'text', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
            'status' => ['position' => 5, 'type' => "enum('todo','in_progress','completed')", 'nullable' => 'NO', 'default' => 'todo', 'extra' => ''],
            'priority' => ['position' => 6, 'type' => "enum('low','medium','high','urgent')", 'nullable' => 'NO', 'default' => 'medium', 'extra' => ''],
            'due_date' => ['position' => 7, 'type' => 'date', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
            'category' => ['position' => 8, 'type' => 'varchar(80)', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
            'completed_at' => ['position' => 9, 'type' => 'datetime', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
            'created_at' => ['position' => 10, 'type' => 'timestamp', 'nullable' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'DEFAULT_GENERATED'],
            'updated_at' => ['position' => 11, 'type' => 'timestamp', 'nullable' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'DEFAULT_GENERATED on update CURRENT_TIMESTAMP'],
        ],
        'indexes' => [
            'PRIMARY' => ['unique' => true, 'type' => 'BTREE', 'columns' => [['name' => 'id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A']]],
            'tasks_user_due_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [
                ['name' => 'user_id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'due_date', 'sequence' => 2, 'sub_part' => null, 'collation' => 'A'],
            ]],
            'tasks_user_status_due_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [
                ['name' => 'user_id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'status', 'sequence' => 2, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'due_date', 'sequence' => 3, 'sub_part' => null, 'collation' => 'A'],
            ]],
            'tasks_user_priority_due_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [
                ['name' => 'user_id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'priority', 'sequence' => 2, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'due_date', 'sequence' => 3, 'sub_part' => null, 'collation' => 'A'],
            ]],
            'tasks_user_category_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [
                ['name' => 'user_id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'category', 'sequence' => 2, 'sub_part' => null, 'collation' => 'A'],
            ]],
        ],
        'constraints' => [
            'PRIMARY' => ['type' => 'PRIMARY KEY', 'columns' => ['id']],
            'tasks_user_fk' => ['type' => 'FOREIGN KEY', 'columns' => ['user_id']],
        ],
        'foreign_keys' => [
            'tasks_user_fk' => [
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
    'name' => '20261126_002_create_tasks',
    'schema' => $schema,
    'up' => static function (PDO $database): void {
        $database->exec(
            "CREATE TABLE tasks (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id BIGINT UNSIGNED NOT NULL,
                title VARCHAR(180) NOT NULL,
                description TEXT NULL,
                status ENUM('todo', 'in_progress', 'completed') NOT NULL DEFAULT 'todo',
                priority ENUM('low', 'medium', 'high', 'urgent') NOT NULL DEFAULT 'medium',
                due_date DATE NULL,
                category VARCHAR(80) NULL,
                completed_at DATETIME NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY tasks_user_due_index (user_id, due_date),
                KEY tasks_user_status_due_index (user_id, status, due_date),
                KEY tasks_user_priority_due_index (user_id, priority, due_date),
                KEY tasks_user_category_index (user_id, category),
                CONSTRAINT tasks_user_fk FOREIGN KEY (user_id) REFERENCES users (id)
                    ON DELETE CASCADE ON UPDATE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    },
];
