<?php

declare(strict_types=1);

$migration = require dirname(__DIR__) . '/database/migrations/20261127_005_create_documents.php';

function expectDocumentSchema(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$phaseOneSchema = $migration['schema']['documents'] ?? null;
expectDocumentSchema(is_array($phaseOneSchema), 'Migration did not expose documents schema metadata.');
expectDocumentSchema(
    $migration['name'] === '20261127_005_create_documents'
        && isset($migration['up'])
        && is_callable($migration['up']),
    'Migration metadata or unapplied callback was invalid.'
);
expectDocumentSchema(
    $phaseOneSchema['columns']['id']['type'] === 'bigint unsigned'
        && $phaseOneSchema['columns']['id']['extra'] === 'auto_increment'
        && $phaseOneSchema['columns']['user_id']['type'] === 'bigint unsigned',
    'Document identifiers do not match the unsigned users ID type.'
);
expectDocumentSchema(
    $phaseOneSchema['columns']['title']['type'] === 'varchar(180)'
        && $phaseOneSchema['columns']['content']['type'] === 'mediumtext'
        && $phaseOneSchema['columns']['category']['type'] === 'varchar(80)'
        && $phaseOneSchema['columns']['category']['nullable'] === 'YES',
    'Migration columns do not match the Documentation foundation contract.'
);
expectDocumentSchema(
    isset($phaseOneSchema['indexes']['documents_user_updated_index'])
        && $phaseOneSchema['foreign_keys']['documents_user_fk']['on_delete'] === 'CASCADE'
        && $phaseOneSchema['foreign_keys']['documents_user_fk']['on_update'] === 'RESTRICT'
        && $phaseOneSchema['foreign_keys']['documents_user_fk']['columns'][0]['referenced_table'] === 'users'
        && $phaseOneSchema['foreign_keys']['documents_user_fk']['columns'][0]['referenced_column'] === 'id',
    'Owner index or user foreign key metadata was incomplete.'
);
expectDocumentSchema(
    $phaseOneSchema['columns']['created_at']['type'] === 'timestamp'
        && $phaseOneSchema['columns']['updated_at']['extra'] === 'DEFAULT_GENERATED on update CURRENT_TIMESTAMP',
    'Migration timestamps do not follow the existing module convention.'
);

$pinMigration = require dirname(__DIR__) . '/database/migrations/20261127_006_add_documents_pinned.php';
$pinSchema = $pinMigration['schema']['documents'] ?? null;
$beforePinSchema = $pinMigration['before_schema']['documents'] ?? null;
expectDocumentSchema(
    $pinMigration['name'] === '20261127_006_add_documents_pinned'
        && is_callable($pinMigration['up'])
        && is_array($pinSchema)
        && is_array($beforePinSchema),
    'Additive pin migration metadata or callback was invalid.'
);
expectDocumentSchema(
    !isset($beforePinSchema['columns']['is_pinned'])
        && $beforePinSchema === $phaseOneSchema
        && $pinSchema['columns']['is_pinned']['position'] === 6
        && $pinSchema['columns']['is_pinned']['type'] === 'tinyint(1)'
        && $pinSchema['columns']['is_pinned']['nullable'] === 'NO'
        && $pinSchema['columns']['is_pinned']['default'] === '0'
        && $pinSchema['columns']['created_at']['position'] === 7
        && $pinSchema['columns']['updated_at']['position'] === 8,
    'Pin migration did not preserve the old schema and add a default-unpinned column.'
);

fwrite(STDOUT, "Document migration metadata tests passed without running the migration.\n");
