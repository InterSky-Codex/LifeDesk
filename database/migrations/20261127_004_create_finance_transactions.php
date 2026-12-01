<?php

declare(strict_types=1);

$schema = [
    'finance_transactions' => [
        'table' => ['type' => 'BASE TABLE', 'engine' => 'InnoDB', 'collation' => 'utf8mb4_0900_ai_ci'],
        'columns' => [
            'id' => ['position' => 1, 'type' => 'bigint unsigned', 'nullable' => 'NO', 'default' => null, 'extra' => 'auto_increment'],
            'user_id' => ['position' => 2, 'type' => 'bigint unsigned', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'type' => ['position' => 3, 'type' => 'varchar(20)', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'amount' => ['position' => 4, 'type' => 'decimal(19,2)', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'currency_code' => ['position' => 5, 'type' => 'char(3)', 'nullable' => 'NO', 'default' => 'IDR', 'extra' => ''],
            'transaction_date' => ['position' => 6, 'type' => 'date', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'category_code' => ['position' => 7, 'type' => 'varchar(40)', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'description' => ['position' => 8, 'type' => 'varchar(500)', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
            'created_at' => ['position' => 9, 'type' => 'timestamp', 'nullable' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'DEFAULT_GENERATED'],
            'updated_at' => ['position' => 10, 'type' => 'timestamp', 'nullable' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'DEFAULT_GENERATED on update CURRENT_TIMESTAMP'],
            'deleted_at' => ['position' => 11, 'type' => 'timestamp', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
        ],
        'indexes' => [
            'PRIMARY' => ['unique' => true, 'type' => 'BTREE', 'columns' => [
                ['name' => 'id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
            ]],
            'finance_user_date_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [
                ['name' => 'user_id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'transaction_date', 'sequence' => 2, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'id', 'sequence' => 3, 'sub_part' => null, 'collation' => 'A'],
            ]],
            'finance_user_type_date_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [
                ['name' => 'user_id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'type', 'sequence' => 2, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'transaction_date', 'sequence' => 3, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'id', 'sequence' => 4, 'sub_part' => null, 'collation' => 'A'],
            ]],
            'finance_user_category_date_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [
                ['name' => 'user_id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'category_code', 'sequence' => 2, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'transaction_date', 'sequence' => 3, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'id', 'sequence' => 4, 'sub_part' => null, 'collation' => 'A'],
            ]],
            'finance_user_deleted_date_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [
                ['name' => 'user_id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'deleted_at', 'sequence' => 2, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'transaction_date', 'sequence' => 3, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'id', 'sequence' => 4, 'sub_part' => null, 'collation' => 'A'],
            ]],
        ],
        'constraints' => [
            'PRIMARY' => ['type' => 'PRIMARY KEY', 'columns' => ['id']],
            'finance_user_fk' => ['type' => 'FOREIGN KEY', 'columns' => ['user_id']],
            'finance_amount_check' => ['type' => 'CHECK', 'columns' => []],
            'finance_category_check' => ['type' => 'CHECK', 'columns' => []],
            'finance_currency_check' => ['type' => 'CHECK', 'columns' => []],
            'finance_type_check' => ['type' => 'CHECK', 'columns' => []],
        ],
        'foreign_keys' => [
            'finance_user_fk' => [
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
        'checks' => [
            'finance_amount_check',
            'finance_category_check',
            'finance_currency_check',
            'finance_type_check',
        ],
    ],
];

return [
    'name' => '20261127_004_create_finance_transactions',
    'schema' => $schema,
    'up' => static function (PDO $database): void {
        $database->exec(
            "CREATE TABLE finance_transactions (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id BIGINT UNSIGNED NOT NULL,
                `type` VARCHAR(20) NOT NULL,
                amount DECIMAL(19,2) NOT NULL,
                currency_code CHAR(3) NOT NULL DEFAULT 'IDR',
                transaction_date DATE NOT NULL,
                category_code VARCHAR(40) NOT NULL,
                description VARCHAR(500) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                deleted_at TIMESTAMP NULL DEFAULT NULL,
                PRIMARY KEY (id),
                KEY finance_user_date_index (user_id, transaction_date, id),
                KEY finance_user_type_date_index (user_id, `type`, transaction_date, id),
                KEY finance_user_category_date_index (user_id, category_code, transaction_date, id),
                KEY finance_user_deleted_date_index (user_id, deleted_at, transaction_date, id),
                CONSTRAINT finance_user_fk FOREIGN KEY (user_id) REFERENCES users (id)
                    ON DELETE CASCADE ON UPDATE RESTRICT,
                CONSTRAINT finance_amount_check CHECK (amount > 0 AND amount = FLOOR(amount)),
                CONSTRAINT finance_category_check CHECK (
                    category_code IN (
                        'salary', 'freelance', 'business', 'investment', 'gift', 'other',
                        'food', 'transportation', 'housing', 'bills', 'shopping', 'health',
                        'education', 'entertainment', 'personal'
                    )
                ),
                CONSTRAINT finance_currency_check CHECK (currency_code = 'IDR'),
                CONSTRAINT finance_type_check CHECK (`type` IN ('income', 'expense'))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    },
];
