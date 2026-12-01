<?php

declare(strict_types=1);

$previousMigration = require __DIR__ . '/20261127_005_create_documents.php';
$beforeSchema = $previousMigration['schema'];
$schema = $beforeSchema;
$schema['documents']['columns']['is_pinned'] = [
    'position' => 6,
    'type' => 'tinyint(1)',
    'nullable' => 'NO',
    'default' => '0',
    'extra' => '',
];
$schema['documents']['columns']['created_at']['position'] = 7;
$schema['documents']['columns']['updated_at']['position'] = 8;

return [
    'name' => '20261127_006_add_documents_pinned',
    'before_schema' => $beforeSchema,
    'schema' => $schema,
    'up' => static function (PDO $database): void {
        $database->exec(
            'ALTER TABLE documents
             ADD COLUMN is_pinned TINYINT(1) NOT NULL DEFAULT 0 AFTER category'
        );
    },
];
