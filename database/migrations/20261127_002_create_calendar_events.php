<?php

declare(strict_types=1);

$schema = [
    'calendar_events' => [
        'table' => ['type' => 'BASE TABLE', 'engine' => 'InnoDB', 'collation' => 'utf8mb4_0900_ai_ci'],
        'columns' => [
            'id' => ['position' => 1, 'type' => 'bigint unsigned', 'nullable' => 'NO', 'default' => null, 'extra' => 'auto_increment'],
            'user_id' => ['position' => 2, 'type' => 'bigint unsigned', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'title' => ['position' => 3, 'type' => 'varchar(180)', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'description' => ['position' => 4, 'type' => 'text', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
            'location' => ['position' => 5, 'type' => 'varchar(255)', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
            'category' => ['position' => 6, 'type' => 'varchar(80)', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
            'is_all_day' => ['position' => 7, 'type' => 'tinyint(1)', 'nullable' => 'NO', 'default' => '0', 'extra' => ''],
            'start_at_utc' => ['position' => 8, 'type' => 'datetime', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
            'end_at_utc' => ['position' => 9, 'type' => 'datetime', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
            'start_date' => ['position' => 10, 'type' => 'date', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
            'end_date_exclusive' => ['position' => 11, 'type' => 'date', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
            'created_at_utc' => ['position' => 12, 'type' => 'datetime', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'updated_at_utc' => ['position' => 13, 'type' => 'datetime', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
        ],
        'indexes' => [
            'PRIMARY' => ['unique' => true, 'type' => 'BTREE', 'columns' => [['name' => 'id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A']]],
            'calendar_events_user_timed_start_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [
                ['name' => 'user_id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'start_at_utc', 'sequence' => 2, 'sub_part' => null, 'collation' => 'A'],
            ]],
            'calendar_events_user_all_day_start_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [
                ['name' => 'user_id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'start_date', 'sequence' => 2, 'sub_part' => null, 'collation' => 'A'],
            ]],
        ],
        'constraints' => [
            'PRIMARY' => ['type' => 'PRIMARY KEY', 'columns' => ['id']],
            'calendar_events_user_fk' => ['type' => 'FOREIGN KEY', 'columns' => ['user_id']],
            'calendar_events_valid_range' => ['type' => 'CHECK', 'columns' => []],
        ],
        'foreign_keys' => [
            'calendar_events_user_fk' => [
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
        'checks' => ['calendar_events_valid_range'],
    ],
];

return [
    'name' => '20261127_002_create_calendar_events',
    'schema' => $schema,
    'up' => static function (PDO $database): void {
        $database->exec(
            "CREATE TABLE calendar_events (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id BIGINT UNSIGNED NOT NULL,
                title VARCHAR(180) NOT NULL,
                description TEXT NULL,
                location VARCHAR(255) NULL,
                category VARCHAR(80) NULL,
                is_all_day TINYINT(1) NOT NULL DEFAULT 0,
                start_at_utc DATETIME NULL,
                end_at_utc DATETIME NULL,
                start_date DATE NULL,
                end_date_exclusive DATE NULL,
                created_at_utc DATETIME NOT NULL,
                updated_at_utc DATETIME NOT NULL,
                PRIMARY KEY (id),
                KEY calendar_events_user_timed_start_index (user_id, start_at_utc),
                KEY calendar_events_user_all_day_start_index (user_id, start_date),
                CONSTRAINT calendar_events_user_fk FOREIGN KEY (user_id) REFERENCES users (id)
                    ON DELETE CASCADE ON UPDATE RESTRICT,
                CONSTRAINT calendar_events_valid_range CHECK (
                    (
                        is_all_day = 1
                        AND start_date IS NOT NULL
                        AND end_date_exclusive IS NOT NULL
                        AND end_date_exclusive > start_date
                        AND start_at_utc IS NULL
                        AND end_at_utc IS NULL
                    )
                    OR
                    (
                        is_all_day = 0
                        AND start_at_utc IS NOT NULL
                        AND end_at_utc IS NOT NULL
                        AND end_at_utc > start_at_utc
                        AND start_date IS NULL
                        AND end_date_exclusive IS NULL
                    )
                )
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    },
];
