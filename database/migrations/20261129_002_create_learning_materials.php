<?php

declare(strict_types=1);

$schema = [
    'learning_materials' => [
        'table' => ['type' => 'BASE TABLE', 'engine' => 'InnoDB', 'collation' => 'utf8mb4_0900_ai_ci'],
        'columns' => [
            'id' => ['position' => 1, 'type' => 'bigint unsigned', 'nullable' => 'NO', 'default' => null, 'extra' => 'auto_increment'],
            'category_id' => ['position' => 2, 'type' => 'bigint unsigned', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
            'created_by' => ['position' => 3, 'type' => 'bigint unsigned', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'type' => ['position' => 4, 'type' => "enum('article','youtube','external_resource')", 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'status' => ['position' => 5, 'type' => "enum('draft','published')", 'nullable' => 'NO', 'default' => 'draft', 'extra' => ''],
            'title' => ['position' => 6, 'type' => 'varchar(180)', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'slug' => ['position' => 7, 'type' => 'varchar(220)', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'description' => ['position' => 8, 'type' => 'varchar(500)', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'article_content' => ['position' => 9, 'type' => 'mediumtext', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
            'source_url' => ['position' => 10, 'type' => 'varchar(2048)', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
            'youtube_video_id' => ['position' => 11, 'type' => 'varchar(11)', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
            'created_at' => ['position' => 12, 'type' => 'timestamp', 'nullable' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'DEFAULT_GENERATED'],
            'updated_at' => ['position' => 13, 'type' => 'timestamp', 'nullable' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'DEFAULT_GENERATED on update CURRENT_TIMESTAMP'],
            'published_at' => ['position' => 14, 'type' => 'timestamp', 'nullable' => 'YES', 'default' => null, 'extra' => ''],
        ],
        'indexes' => [
            'PRIMARY' => ['unique' => true, 'type' => 'BTREE', 'columns' => [
                ['name' => 'id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
            ]],
            'learning_materials_slug_unique' => ['unique' => true, 'type' => 'BTREE', 'columns' => [
                ['name' => 'slug', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
            ]],
            'learning_materials_published_listing_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [
                ['name' => 'status', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'published_at', 'sequence' => 2, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'id', 'sequence' => 3, 'sub_part' => null, 'collation' => 'A'],
            ]],
            'learning_materials_category_listing_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [
                ['name' => 'category_id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'status', 'sequence' => 2, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'published_at', 'sequence' => 3, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'id', 'sequence' => 4, 'sub_part' => null, 'collation' => 'A'],
            ]],
            'learning_materials_type_listing_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [
                ['name' => 'type', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'status', 'sequence' => 2, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'published_at', 'sequence' => 3, 'sub_part' => null, 'collation' => 'A'],
                ['name' => 'id', 'sequence' => 4, 'sub_part' => null, 'collation' => 'A'],
            ]],
            'learning_materials_created_by_index' => ['unique' => false, 'type' => 'BTREE', 'columns' => [
                ['name' => 'created_by', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A'],
            ]],
        ],
        'constraints' => [
            'PRIMARY' => ['type' => 'PRIMARY KEY', 'columns' => ['id']],
            'learning_materials_slug_unique' => ['type' => 'UNIQUE', 'columns' => ['slug']],
            'learning_materials_category_fk' => ['type' => 'FOREIGN KEY', 'columns' => ['category_id']],
            'learning_materials_created_by_fk' => ['type' => 'FOREIGN KEY', 'columns' => ['created_by']],
            'learning_materials_publication_state_check' => ['type' => 'CHECK', 'columns' => []],
            'learning_materials_type_fields_check' => ['type' => 'CHECK', 'columns' => []],
        ],
        'foreign_keys' => [
            'learning_materials_category_fk' => [
                'on_update' => 'RESTRICT',
                'on_delete' => 'RESTRICT',
                'columns' => [[
                    'local_column' => 'category_id',
                    'sequence' => 1,
                    'referenced_table' => 'learning_categories',
                    'referenced_column' => 'id',
                ]],
            ],
            'learning_materials_created_by_fk' => [
                'on_update' => 'RESTRICT',
                'on_delete' => 'RESTRICT',
                'columns' => [[
                    'local_column' => 'created_by',
                    'sequence' => 1,
                    'referenced_table' => 'users',
                    'referenced_column' => 'id',
                ]],
            ],
        ],
        'checks' => [
            'learning_materials_publication_state_check',
            'learning_materials_type_fields_check',
        ],
    ],
];

return [
    'name' => '20261129_002_create_learning_materials',
    'schema' => $schema,
    'up' => static function (PDO $database): void {
        $database->exec(
            "CREATE TABLE learning_materials (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                category_id BIGINT UNSIGNED NULL,
                created_by BIGINT UNSIGNED NOT NULL,
                `type` ENUM('article', 'youtube', 'external_resource') NOT NULL,
                status ENUM('draft', 'published') NOT NULL DEFAULT 'draft',
                title VARCHAR(180) NOT NULL,
                slug VARCHAR(220) NOT NULL,
                description VARCHAR(500) NOT NULL,
                article_content MEDIUMTEXT NULL,
                source_url VARCHAR(2048) NULL,
                youtube_video_id VARCHAR(11) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                published_at TIMESTAMP NULL DEFAULT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY learning_materials_slug_unique (slug),
                KEY learning_materials_published_listing_index (status, published_at, id),
                KEY learning_materials_category_listing_index (category_id, status, published_at, id),
                KEY learning_materials_type_listing_index (`type`, status, published_at, id),
                KEY learning_materials_created_by_index (created_by),
                CONSTRAINT learning_materials_category_fk FOREIGN KEY (category_id) REFERENCES learning_categories (id)
                    ON DELETE RESTRICT ON UPDATE RESTRICT,
                CONSTRAINT learning_materials_created_by_fk FOREIGN KEY (created_by) REFERENCES users (id)
                    ON DELETE RESTRICT ON UPDATE RESTRICT,
                CONSTRAINT learning_materials_publication_state_check CHECK (
                    (`status` = 'published' AND published_at IS NOT NULL)
                    OR (`status` = 'draft' AND published_at IS NULL)
                ),
                CONSTRAINT learning_materials_type_fields_check CHECK (
                    (
                        `type` = 'article'
                        AND article_content IS NOT NULL
                        AND source_url IS NULL
                        AND youtube_video_id IS NULL
                    )
                    OR (
                        `type` = 'youtube'
                        AND article_content IS NULL
                        AND source_url IS NOT NULL
                        AND youtube_video_id IS NOT NULL
                    )
                    OR (
                        `type` = 'external_resource'
                        AND article_content IS NULL
                        AND source_url IS NOT NULL
                        AND youtube_video_id IS NULL
                    )
                )
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    },
];
