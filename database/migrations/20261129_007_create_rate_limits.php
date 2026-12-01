<?php

declare(strict_types=1);

$schema = array (
  'rate_limits' => 
  array (
    'table' => 
    array (
      'type' => 'BASE TABLE',
      'engine' => 'InnoDB',
      'collation' => 'utf8mb4_0900_ai_ci',
    ),
    'columns' => 
    array (
      'rate_key' => 
      array (
        'position' => 1,
        'type' => 'varchar(64)',
        'nullable' => 'NO',
        'default' => NULL,
        'extra' => '',
      ),
      'hits' => 
      array (
        'position' => 2,
        'type' => 'int unsigned',
        'nullable' => 'NO',
        'default' => '1',
        'extra' => '',
      ),
      'reset_at' => 
      array (
        'position' => 3,
        'type' => 'bigint unsigned',
        'nullable' => 'NO',
        'default' => NULL,
        'extra' => '',
      ),
    ),
    'indexes' => 
    array (
      'rate_limits_reset_at_index' => 
      array (
        'unique' => false,
        'type' => 'BTREE',
        'columns' => 
        array (
          0 => 
          array (
            'name' => 'reset_at',
            'sequence' => 1,
            'sub_part' => NULL,
            'collation' => 'A',
          ),
        ),
      ),
      'PRIMARY' => 
      array (
        'unique' => true,
        'type' => 'BTREE',
        'columns' => 
        array (
          0 => 
          array (
            'name' => 'rate_key',
            'sequence' => 1,
            'sub_part' => NULL,
            'collation' => 'A',
          ),
        ),
      ),
    ),
    'constraints' => 
    array (
      'PRIMARY' => 
      array (
        'type' => 'PRIMARY KEY',
        'columns' => 
        array (
          0 => 'rate_key',
        ),
      ),
    ),
    'foreign_keys' => 
    array (
    ),
    'checks' => 
    array (
    ),
  ),
);

return [
    'name' => '20261129_007_create_rate_limits',
    'schema' => $schema,
    'up' => static function (PDO $database): void {
        $database->exec(
            "CREATE TABLE rate_limits (
            rate_key VARCHAR(64) NOT NULL,
            hits INT UNSIGNED NOT NULL DEFAULT 1,
            reset_at BIGINT UNSIGNED NOT NULL,
            PRIMARY KEY (rate_key),
            KEY rate_limits_reset_at_index (reset_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    },
];
