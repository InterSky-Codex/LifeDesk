<?php

declare(strict_types=1);

$migration = require dirname(__DIR__) . '/database/migrations/20261127_004_create_finance_transactions.php';
if (
    $migration['name'] !== '20261127_004_create_finance_transactions'
    || !is_callable($migration['up'])
) {
    throw new RuntimeException('Finance migration metadata is incomplete.');
}

$schema = $migration['schema']['finance_transactions'] ?? null;
if (!is_array($schema)) {
    throw new RuntimeException('Finance transaction schema metadata is missing.');
}
if (
    $schema['table']['engine'] !== 'InnoDB'
    || $schema['table']['collation'] !== 'utf8mb4_0900_ai_ci'
    || $schema['columns']['amount']['type'] !== 'decimal(19,2)'
    || $schema['columns']['transaction_date']['type'] !== 'date'
    || $schema['columns']['deleted_at']['nullable'] !== 'YES'
) {
    throw new RuntimeException('Finance table metadata does not match the approved schema.');
}
if (
    $schema['foreign_keys']['finance_user_fk']['on_delete'] !== 'CASCADE'
    || $schema['foreign_keys']['finance_user_fk']['on_update'] !== 'RESTRICT'
    || $schema['foreign_keys']['finance_user_fk']['columns'][0]['referenced_table'] !== 'users'
) {
    throw new RuntimeException('Finance user foreign-key metadata is incorrect.');
}
foreach ([
    'finance_user_date_index',
    'finance_user_type_date_index',
    'finance_user_category_date_index',
    'finance_user_deleted_date_index',
] as $index) {
    if (!isset($schema['indexes'][$index])) {
        throw new RuntimeException('Required Finance index is missing: ' . $index);
    }
}
if (count($schema['checks']) !== 4) {
    throw new RuntimeException('Expected Finance database checks were not declared.');
}

fwrite(STDOUT, "Finance migration metadata tests passed without running the migration.\n");
