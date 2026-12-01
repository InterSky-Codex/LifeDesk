<?php

declare(strict_types=1);

$schema = array (
  'user_invitations' => 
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
      'name' => 
      array (
        'position' => 3,
        'type' => 'varchar(120)',
        'nullable' => 'NO',
        'default' => NULL,
        'extra' => '',
      ),
      'role' => 
      array (
        'position' => 4,
        'type' => 'enum(\'administrator\',\'regular_user\')',
        'nullable' => 'NO',
        'default' => 'regular_user',
        'extra' => '',
      ),
      'token_hash' => 
      array (
        'position' => 5,
        'type' => 'varchar(64)',
        'nullable' => 'NO',
        'default' => NULL,
        'extra' => '',
      ),
      'invited_by' => 
      array (
        'position' => 6,
        'type' => 'bigint unsigned',
        'nullable' => 'NO',
        'default' => NULL,
        'extra' => '',
      ),
      'status' => 
      array (
        'position' => 7,
        'type' => 'enum(\'pending\',\'accepted\',\'revoked\',\'expired\')',
        'nullable' => 'NO',
        'default' => 'pending',
        'extra' => '',
      ),
      'delivery_status' => 
      array (
        'position' => 8,
        'type' => 'enum(\'pending\',\'sent\',\'failed\',\'unconfigured\')',
        'nullable' => 'NO',
        'default' => 'pending',
        'extra' => '',
      ),
      'sent_at' => 
      array (
        'position' => 9,
        'type' => 'timestamp',
        'nullable' => 'YES',
        'default' => NULL,
        'extra' => '',
      ),
      'last_attempted_at' => 
      array (
        'position' => 10,
        'type' => 'timestamp',
        'nullable' => 'YES',
        'default' => NULL,
        'extra' => '',
      ),
      'delivery_error' => 
      array (
        'position' => 11,
        'type' => 'varchar(255)',
        'nullable' => 'YES',
        'default' => NULL,
        'extra' => '',
      ),
      'expires_at' => 
      array (
        'position' => 12,
        'type' => 'timestamp',
        'nullable' => 'NO',
        'default' => NULL,
        'extra' => '',
      ),
      'accepted_at' => 
      array (
        'position' => 13,
        'type' => 'timestamp',
        'nullable' => 'YES',
        'default' => NULL,
        'extra' => '',
      ),
      'pending_email' => 
      array (
        'position' => 14,
        'type' => 'varchar(254)',
        'nullable' => 'YES',
        'default' => NULL,
        'extra' => 'STORED GENERATED',
      ),
      'created_at' => 
      array (
        'position' => 15,
        'type' => 'timestamp',
        'nullable' => 'NO',
        'default' => 'CURRENT_TIMESTAMP',
        'extra' => 'DEFAULT_GENERATED',
      ),
      'updated_at' => 
      array (
        'position' => 16,
        'type' => 'timestamp',
        'nullable' => 'NO',
        'default' => 'CURRENT_TIMESTAMP',
        'extra' => 'DEFAULT_GENERATED on update CURRENT_TIMESTAMP',
      ),
    ),
    'indexes' => 
    array (
      'user_invitations_email_index' => 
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
      'user_invitations_invited_by_fk' => 
      array (
        'unique' => false,
        'type' => 'BTREE',
        'columns' => 
        array (
          0 => 
          array (
            'name' => 'invited_by',
            'sequence' => 1,
            'sub_part' => NULL,
            'collation' => 'A',
          ),
        ),
      ),
      'user_invitations_pending_email_unique' => 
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
      'user_invitations_status_expires_index' => 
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
          1 => 
          array (
            'name' => 'expires_at',
            'sequence' => 2,
            'sub_part' => NULL,
            'collation' => 'A',
          ),
        ),
      ),
      'user_invitations_token_hash_unique' => 
      array (
        'unique' => true,
        'type' => 'BTREE',
        'columns' => 
        array (
          0 => 
          array (
            'name' => 'token_hash',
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
      'user_invitations_invited_by_fk' => 
      array (
        'type' => 'FOREIGN KEY',
        'columns' => 
        array (
          0 => 'invited_by',
        ),
      ),
      'user_invitations_pending_email_unique' => 
      array (
        'type' => 'UNIQUE',
        'columns' => 
        array (
          0 => 'pending_email',
        ),
      ),
      'user_invitations_token_hash_unique' => 
      array (
        'type' => 'UNIQUE',
        'columns' => 
        array (
          0 => 'token_hash',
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
      'user_invitations_invited_by_fk' => 
      array (
        'on_update' => 'RESTRICT',
        'on_delete' => 'RESTRICT',
        'columns' => 
        array (
          0 => 
          array (
            'local_column' => 'invited_by',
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
    'name' => '20261129_004_create_user_invitations',
    'schema' => $schema,
    'up' => static function (PDO $database): void {
        $database->exec(
            "CREATE TABLE user_invitations (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            email VARCHAR(254) NOT NULL,
            name VARCHAR(120) NOT NULL,
            role ENUM('administrator', 'regular_user') NOT NULL DEFAULT 'regular_user',
            token_hash VARCHAR(64) NOT NULL,
            invited_by BIGINT UNSIGNED NOT NULL,
            status ENUM('pending', 'accepted', 'revoked', 'expired') NOT NULL DEFAULT 'pending',
            delivery_status ENUM('pending', 'sent', 'failed', 'unconfigured') NOT NULL DEFAULT 'pending',
            sent_at TIMESTAMP NULL DEFAULT NULL,
            last_attempted_at TIMESTAMP NULL DEFAULT NULL,
            delivery_error VARCHAR(255) NULL DEFAULT NULL,
            expires_at TIMESTAMP NOT NULL,
            accepted_at TIMESTAMP NULL DEFAULT NULL,
            pending_email VARCHAR(254) GENERATED ALWAYS AS (IF(status = 'pending', email, NULL)) STORED,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY user_invitations_token_hash_unique (token_hash),
            UNIQUE KEY user_invitations_pending_email_unique (pending_email),
            KEY user_invitations_email_index (email),
            KEY user_invitations_status_expires_index (status, expires_at),
            CONSTRAINT user_invitations_invited_by_fk FOREIGN KEY (invited_by) REFERENCES users (id)
                ON DELETE RESTRICT ON UPDATE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    },
];
