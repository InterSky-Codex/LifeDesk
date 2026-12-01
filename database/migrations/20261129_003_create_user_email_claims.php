<?php

declare(strict_types=1);

$schema = array (
  'user_email_claims' => 
  array (
    'table' => 
    array (
      'type' => 'BASE TABLE',
      'engine' => 'InnoDB',
      'collation' => 'utf8mb4_0900_ai_ci',
    ),
    'columns' => 
    array (
      'id' => 
      array (
        'position' => 1,
        'type' => 'bigint unsigned',
        'nullable' => 'NO',
        'default' => NULL,
        'extra' => 'auto_increment',
      ),
      'email' => 
      array (
        'position' => 2,
        'type' => 'varchar(254)',
        'nullable' => 'NO',
        'default' => NULL,
        'extra' => '',
      ),
      'claim_type' => 
      array (
        'position' => 3,
        'type' => 'enum(\'invitation\',\'registration\')',
        'nullable' => 'NO',
        'default' => NULL,
        'extra' => '',
      ),
      'claim_id' => 
      array (
        'position' => 4,
        'type' => 'bigint unsigned',
        'nullable' => 'NO',
        'default' => NULL,
        'extra' => '',
      ),
      'created_at' => 
      array (
        'position' => 5,
        'type' => 'timestamp',
        'nullable' => 'NO',
        'default' => 'CURRENT_TIMESTAMP',
        'extra' => 'DEFAULT_GENERATED',
      ),
    ),
    'indexes' => 
    array (
      'user_email_claims_email_unique' => 
      array (
        'unique' => true,
        'type' => 'BTREE',
        'columns' => 
        array (
          0 => 
          array (
            'name' => 'email',
            'sequence' => 1,
            'sub_part' => NULL,
            'collation' => 'A',
          ),
        ),
      ),
      'user_email_claims_lookup_index' => 
      array (
        'unique' => false,
        'type' => 'BTREE',
        'columns' => 
        array (
          0 => 
          array (
            'name' => 'claim_type',
            'sequence' => 1,
            'sub_part' => NULL,
            'collation' => 'A',
          ),
          1 => 
          array (
            'name' => 'claim_id',
            'sequence' => 2,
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
            'name' => 'id',
            'sequence' => 1,
            'sub_part' => NULL,
            'collation' => 'A',
          ),
        ),
      ),
    ),
    'constraints' => 
    array (
      'user_email_claims_email_unique' => 
      array (
        'type' => 'UNIQUE',
        'columns' => 
        array (
          0 => 'email',
        ),
      ),
      'PRIMARY' => 
      array (
        'type' => 'PRIMARY KEY',
        'columns' => 
        array (
          0 => 'id',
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
    'name' => '20261129_003_create_user_email_claims',
    'schema' => $schema,
    'up' => static function (PDO $database): void {
        $database->exec(
            "CREATE TABLE user_email_claims (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            email VARCHAR(254) NOT NULL,
            claim_type ENUM('invitation', 'registration') NOT NULL,
            claim_id BIGINT UNSIGNED NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY user_email_claims_email_unique (email),
            KEY user_email_claims_lookup_index (claim_type, claim_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    },
];
