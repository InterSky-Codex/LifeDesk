<?php

declare(strict_types=1);

$schema = array (
  'user_registration_requests' => 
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
      'name' => 
      array (
        'position' => 2,
        'type' => 'varchar(120)',
        'nullable' => 'NO',
        'default' => NULL,
        'extra' => '',
      ),
      'email' => 
      array (
        'position' => 3,
        'type' => 'varchar(254)',
        'nullable' => 'NO',
        'default' => NULL,
        'extra' => '',
      ),
      'password_hash' => 
      array (
        'position' => 4,
        'type' => 'varchar(255)',
        'nullable' => 'YES',
        'default' => NULL,
        'extra' => '',
      ),
      'status' => 
      array (
        'position' => 5,
        'type' => 'enum(\'pending\',\'approved\',\'rejected\',\'expired\')',
        'nullable' => 'NO',
        'default' => 'pending',
        'extra' => '',
      ),
      'reviewed_by' => 
      array (
        'position' => 6,
        'type' => 'bigint unsigned',
        'nullable' => 'YES',
        'default' => NULL,
        'extra' => '',
      ),
      'reviewed_at' => 
      array (
        'position' => 7,
        'type' => 'timestamp',
        'nullable' => 'YES',
        'default' => NULL,
        'extra' => '',
      ),
      'pending_email' => 
      array (
        'position' => 8,
        'type' => 'varchar(254)',
        'nullable' => 'YES',
        'default' => NULL,
        'extra' => 'STORED GENERATED',
      ),
      'created_at' => 
      array (
        'position' => 9,
        'type' => 'timestamp',
        'nullable' => 'NO',
        'default' => 'CURRENT_TIMESTAMP',
        'extra' => 'DEFAULT_GENERATED',
      ),
      'updated_at' => 
      array (
        'position' => 10,
        'type' => 'timestamp',
        'nullable' => 'NO',
        'default' => 'CURRENT_TIMESTAMP',
        'extra' => 'DEFAULT_GENERATED on update CURRENT_TIMESTAMP',
      ),
    ),
    'indexes' => 
    array (
      'user_registration_requests_email_index' => 
      array (
        'unique' => false,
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
      'user_registration_requests_pending_email_unique' => 
      array (
        'unique' => true,
        'type' => 'BTREE',
        'columns' => 
        array (
          0 => 
          array (
            'name' => 'pending_email',
            'sequence' => 1,
            'sub_part' => NULL,
            'collation' => 'A',
          ),
        ),
      ),
      'user_registration_requests_reviewed_by_fk' => 
      array (
        'unique' => false,
        'type' => 'BTREE',
        'columns' => 
        array (
          0 => 
          array (
            'name' => 'reviewed_by',
            'sequence' => 1,
            'sub_part' => NULL,
            'collation' => 'A',
          ),
        ),
      ),
      'user_registration_requests_status_index' => 
      array (
        'unique' => false,
        'type' => 'BTREE',
        'columns' => 
        array (
          0 => 
          array (
            'name' => 'status',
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
      'user_registration_requests_pending_email_unique' => 
      array (
        'type' => 'UNIQUE',
        'columns' => 
        array (
          0 => 'pending_email',
        ),
      ),
      'user_registration_requests_reviewed_by_fk' => 
      array (
        'type' => 'FOREIGN KEY',
        'columns' => 
        array (
          0 => 'reviewed_by',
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
      'user_registration_requests_reviewed_by_fk' => 
      array (
        'on_update' => 'RESTRICT',
        'on_delete' => 'SET NULL',
        'columns' => 
        array (
          0 => 
          array (
            'local_column' => 'reviewed_by',
            'sequence' => 1,
            'referenced_table' => 'users',
            'referenced_column' => 'id',
          ),
        ),
      ),
    ),
    'checks' => 
    array (
    ),
  ),
);

return [
    'name' => '20261129_005_create_user_registration_requests',
    'schema' => $schema,
    'up' => static function (PDO $database): void {
        $database->exec(
            "CREATE TABLE user_registration_requests (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(120) NOT NULL,
            email VARCHAR(254) NOT NULL,
            password_hash VARCHAR(255) NULL DEFAULT NULL,
            status ENUM('pending', 'approved', 'rejected', 'expired') NOT NULL DEFAULT 'pending',
            reviewed_by BIGINT UNSIGNED NULL DEFAULT NULL,
            reviewed_at TIMESTAMP NULL DEFAULT NULL,
            pending_email VARCHAR(254) GENERATED ALWAYS AS (IF(status = 'pending', email, NULL)) STORED,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY user_registration_requests_pending_email_unique (pending_email),
            KEY user_registration_requests_email_index (email),
            KEY user_registration_requests_status_index (status),
            CONSTRAINT user_registration_requests_reviewed_by_fk FOREIGN KEY (reviewed_by) REFERENCES users (id)
                ON DELETE SET NULL ON UPDATE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    },
];
