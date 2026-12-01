<?php

declare(strict_types=1);

$categoriesMigrationPath = dirname(__DIR__) . '/database/migrations/20261129_001_create_learning_categories.php';
$materialsMigrationPath = dirname(__DIR__) . '/database/migrations/20261129_002_create_learning_materials.php';
$categoriesMigration = require $categoriesMigrationPath;
$materialsMigration = require $materialsMigrationPath;

function expectLearningSchema(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function migrationSql(string $path): string
{
    $source = file_get_contents($path);
    if ($source === false) {
        throw new RuntimeException('Unable to read migration source.');
    }

    return preg_replace('/\s+/', ' ', $source) ?? $source;
}

expectLearningSchema(
    $categoriesMigration['name'] === '20261129_001_create_learning_categories'
        && is_callable($categoriesMigration['up'])
        && $materialsMigration['name'] === '20261129_002_create_learning_materials'
        && is_callable($materialsMigration['up']),
    'Learning migration metadata or ordering is invalid.'
);

$categories = $categoriesMigration['schema']['learning_categories'] ?? null;
expectLearningSchema(is_array($categories), 'Category schema metadata is missing.');
expectLearningSchema(
    $categories['table']['engine'] === 'InnoDB'
        && $categories['table']['collation'] === 'utf8mb4_0900_ai_ci'
        && $categories['columns']['id']['type'] === 'bigint unsigned'
        && $categories['columns']['id']['extra'] === 'auto_increment'
        && $categories['columns']['name']['type'] === 'varchar(100)'
        && $categories['columns']['name']['nullable'] === 'NO'
        && $categories['columns']['created_at']['type'] === 'timestamp'
        && $categories['columns']['updated_at']['extra'] === 'DEFAULT_GENERATED on update CURRENT_TIMESTAMP',
    'Category columns or table settings do not match the approved schema.'
);
expectLearningSchema(
    $categories['indexes']['learning_categories_name_unique']['unique'] === true
        && $categories['indexes']['learning_categories_name_unique']['columns'][0]['name'] === 'name'
        && $categories['constraints']['learning_categories_name_unique']['type'] === 'UNIQUE',
    'Category name uniqueness is missing from the schema contract.'
);

$materials = $materialsMigration['schema']['learning_materials'] ?? null;
expectLearningSchema(is_array($materials), 'Material schema metadata is missing.');
expectLearningSchema(
    $materials['table']['engine'] === 'InnoDB'
        && $materials['table']['collation'] === 'utf8mb4_0900_ai_ci'
        && $materials['columns']['category_id']['nullable'] === 'YES'
        && $materials['columns']['created_by']['type'] === 'bigint unsigned'
        && $materials['columns']['type']['type'] === "enum('article','youtube','external_resource')"
        && $materials['columns']['status']['type'] === "enum('draft','published')"
        && $materials['columns']['status']['default'] === 'draft'
        && $materials['columns']['title']['type'] === 'varchar(180)'
        && $materials['columns']['slug']['type'] === 'varchar(220)'
        && $materials['columns']['description']['type'] === 'varchar(500)'
        && $materials['columns']['article_content']['type'] === 'mediumtext'
        && $materials['columns']['source_url']['type'] === 'varchar(2048)'
        && $materials['columns']['youtube_video_id']['type'] === 'varchar(11)'
        && $materials['columns']['published_at']['nullable'] === 'YES'
        && $materials['columns']['published_at']['default'] === null,
    'Material columns do not match the approved schema.'
);

expectLearningSchema(
    $materials['indexes']['learning_materials_slug_unique']['unique'] === true
        && $materials['indexes']['learning_materials_slug_unique']['columns'][0]['name'] === 'slug',
    'Unique slug lookup is missing.'
);
foreach ([
    'learning_materials_published_listing_index' => ['status', 'published_at', 'id'],
    'learning_materials_category_listing_index' => ['category_id', 'status', 'published_at', 'id'],
    'learning_materials_type_listing_index' => ['type', 'status', 'published_at', 'id'],
    'learning_materials_created_by_index' => ['created_by'],
] as $indexName => $expectedColumns) {
    $actualColumns = array_column($materials['indexes'][$indexName]['columns'] ?? [], 'name');
    expectLearningSchema(
        $actualColumns === $expectedColumns,
        'Material index is missing or has an unexpected column order: ' . $indexName
    );
}

foreach ([
    'learning_materials_category_fk' => ['category_id', 'learning_categories'],
    'learning_materials_created_by_fk' => ['created_by', 'users'],
] as $foreignKeyName => [$localColumn, $referencedTable]) {
    $foreignKey = $materials['foreign_keys'][$foreignKeyName] ?? null;
    expectLearningSchema(
        is_array($foreignKey)
            && $foreignKey['on_delete'] === 'RESTRICT'
            && $foreignKey['on_update'] === 'RESTRICT'
            && $foreignKey['columns'][0]['local_column'] === $localColumn
            && $foreignKey['columns'][0]['referenced_table'] === $referencedTable
            && $foreignKey['columns'][0]['referenced_column'] === 'id',
        'Material foreign-key metadata is incorrect: ' . $foreignKeyName
    );
}

expectLearningSchema(
    $materials['checks'] === [
        'learning_materials_publication_state_check',
        'learning_materials_type_fields_check',
    ],
    'Type-specific or publication consistency checks are missing.'
);

$categoriesSql = migrationSql($categoriesMigrationPath);
$materialsSql = migrationSql($materialsMigrationPath);
expectLearningSchema(
    str_contains($categoriesSql, 'UNIQUE KEY learning_categories_name_unique (name)'),
    'Category unique constraint is absent from the migration SQL.'
);
foreach ([
    'KEY learning_materials_published_listing_index (status, published_at, id)',
    'KEY learning_materials_category_listing_index (category_id, status, published_at, id)',
    'KEY learning_materials_type_listing_index (`type`, status, published_at, id)',
    'KEY learning_materials_created_by_index (created_by)',
    'CONSTRAINT learning_materials_category_fk FOREIGN KEY (category_id) REFERENCES learning_categories (id) ON DELETE RESTRICT ON UPDATE RESTRICT',
    'CONSTRAINT learning_materials_created_by_fk FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE RESTRICT ON UPDATE RESTRICT',
    'CONSTRAINT learning_materials_publication_state_check CHECK (',
    'CONSTRAINT learning_materials_type_fields_check CHECK (',
    '`status` = \'published\' AND published_at IS NOT NULL',
    '`status` = \'draft\' AND published_at IS NULL',
    '`type` = \'article\' AND article_content IS NOT NULL AND source_url IS NULL AND youtube_video_id IS NULL',
    '`type` = \'youtube\' AND article_content IS NULL AND source_url IS NOT NULL AND youtube_video_id IS NOT NULL',
    '`type` = \'external_resource\' AND article_content IS NULL AND source_url IS NOT NULL AND youtube_video_id IS NULL',
] as $sqlContract) {
    expectLearningSchema(
        str_contains($materialsSql, $sqlContract),
        'Material migration SQL is missing a schema contract: ' . $sqlContract
    );
}

fwrite(STDOUT, "Learning migration schema tests passed without connecting to a database or invoking migrations.\n");
