<?php

declare(strict_types=1);

$schema = array (
  'audit_logs' => 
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
      'actor_id' => 
      array (
        'position' => 2,
        'type' => 'bigint unsigned',
        'nullable' => 'YES',
        'default' => NULL,
        'extra' => '',
      ),
      'action' => 
      array (
        'position' => 3,
        'type' => 'varchar(60)',
        'nullable' => 'NO',
        'default' => NULL,
        'extra' => '',
      ),
      'target_type' => 
      array (
        'position' => 4,
        'type' => 'varchar(40)',
        'nullable' => 'NO',
        'default' => NULL,
        'extra' => '',
      ),
      'target_id' => 
      array (
        'position' => 5,
        'type' => 'bigint unsigned',
        'nullable' => 'YES',
        'default' => NULL,
        'extra' => '',
      ),
      'details' => 
      array (
        'position' => 6,
        'type' => 'json',
        'nullable' => 'YES',
        'default' => NULL,
        'extra' => '',
      ),
      'ip_address' => 
      array (
        'position' => 7,
        'type' => 'varchar(45)',
        'nullable' => 'YES',
        'default' => NULL,
        'extra' => '',
      ),
      'created_at' => 
      array (
        'position' => 8,
        'type' => 'timestamp',
        'nullable' => 'NO',
        'default' => 'CURRENT_TIMESTAMP',
        'extra' => 'DEFAULT_GENERATED',
      ),
    ),
    'indexes' => 
    array (
      'audit_logs_action_index' => 
      array (
        'unique' => false,
        'type' => 'BTREE',
        'columns' => 
        array (
          0 => 
          array (
            'name' => 'action',
            'sequence' => 1,
            'sub_part' => NULL,
            'collation' => 'A',
          ),
        ),
      ),
      'audit_logs_actor_index' => 
      array (
        'unique' => false,
        'type' => 'BTREE',
        'columns' => 
        array (
          0 => 
          array (
            'name' => 'actor_id',
            'sequence' => 1,
            'sub_part' => NULL,
            'collation' => 'A',
          ),
        ),
      ),
      'audit_logs_created_at_index' => 
      array (
        'unique' => false,
        'type' => 'BTREE',
        'columns' => 
        array (
          0 => 
          array (
            'name' => 'created_at',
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
      'audit_logs_actor_id_fk' => 
      array (
        'type' => 'FOREIGN KEY',
        'columns' => 
        array (
          0 => 'actor_id',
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
      'audit_logs_actor_id_fk' => 
      array (
        'on_update' => 'RESTRICT',
        'on_delete' => 'SET NULL',
        'columns' => 
        array (
          0 => 
          array (
            'local_column' => 'actor_id',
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
    'name' => '20261129_006_create_audit_logs',
    'schema' => $schema,
    'up' => static function (PDO $database): void {
        $database->exec(
            "CREATE TABLE audit_logs (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            actor_id BIGINT UNSIGNED NULL DEFAULT NULL,
            action VARCHAR(60) NOT NULL,
            target_type VARCHAR(40) NOT NULL,
            target_id BIGINT UNSIGNED NULL DEFAULT NULL,
            details JSON NULL,
            ip_address VARCHAR(45) NULL DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY audit_logs_actor_index (actor_id),
            KEY audit_logs_action_index (action),
            KEY audit_logs_created_at_index (created_at),
            CONSTRAINT audit_logs_actor_id_fk FOREIGN KEY (actor_id) REFERENCES users (id)
                ON DELETE SET NULL ON UPDATE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    },
];
