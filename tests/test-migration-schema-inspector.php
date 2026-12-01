<?php

declare(strict_types=1);

use App\Database\MigrationSchemaInspector;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectInspector(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$foreignKey = [
    'on_update' => 'RESTRICT',
    'on_delete' => 'CASCADE',
    'columns' => [[
        'local_column' => 'user_id',
        'sequence' => 1,
        'referenced_table' => 'users',
        'referenced_column' => 'id',
    ]],
];
$expected = ['tasks' => ['foreign_keys' => ['tasks_user_fk' => $foreignKey]]];
$inspector = new MigrationSchemaInspector();

expectInspector(
    $inspector->schemaDifferences($expected['tasks'], $expected['tasks'], 'tasks') === [],
    'Matching foreign key schema was reported as different.'
);

$mismatched = $expected;
$mismatched['tasks']['foreign_keys']['tasks_user_fk']['columns'][0]['referenced_table'] = 'accounts';
$differences = $inspector->schemaDifferences($expected['tasks'], $mismatched['tasks'], 'tasks');
expectInspector(
    count($differences) === 1 && str_contains($differences[0], 'referenced_table'),
    'Referenced table mismatch was not reported.'
);

$mismatched = $expected;
$mismatched['tasks']['foreign_keys']['tasks_user_fk']['columns'][0]['referenced_column'] = 'uuid';
$mismatched['tasks']['foreign_keys']['tasks_user_fk']['columns'][0]['local_column'] = 'owner_id';
$mismatched['tasks']['foreign_keys']['tasks_user_fk']['on_delete'] = 'SET NULL';
$mismatched['tasks']['foreign_keys']['tasks_user_fk']['on_update'] = 'CASCADE';
$differences = $inspector->schemaDifferences($expected['tasks'], $mismatched['tasks'], 'tasks');
expectInspector(count($differences) === 4, 'Foreign key column or action mismatches were not all reported.');

expectInspector(
    $inspector->unrecordedMigrationState($expected, ['tasks' => $expected['tasks']]) === 'recover',
    'Matching unrecorded schema was not marked for ledger recovery.'
);
expectInspector(
    $inspector->unrecordedMigrationState($expected, ['tasks' => null]) === 'apply',
    'Missing schema was not marked for normal application.'
);

$beforeSchema = [
    'documents' => [
        'columns' => [
            'category' => ['position' => 5, 'type' => 'varchar(80)'],
            'created_at' => ['position' => 6, 'type' => 'timestamp'],
        ],
    ],
];
$afterSchema = [
    'documents' => [
        'columns' => [
            'category' => ['position' => 5, 'type' => 'varchar(80)'],
            'is_pinned' => ['position' => 6, 'type' => 'tinyint(1)'],
            'created_at' => ['position' => 7, 'type' => 'timestamp'],
        ],
    ],
];
expectInspector(
    $inspector->unrecordedMigrationState($afterSchema, ['documents' => $beforeSchema['documents']], $beforeSchema) === 'apply',
    'An exact pre-migration schema was not marked for application.'
);
expectInspector(
    $inspector->unrecordedMigrationState($afterSchema, ['documents' => $afterSchema['documents']], $beforeSchema) === 'recover',
    'An exact post-migration schema was not marked for ledger recovery.'
);

try {
    $inspector->unrecordedMigrationState($afterSchema, ['documents' => null], $beforeSchema);
    throw new RuntimeException('An absent additive-migration baseline was accepted.');
} catch (RuntimeException $exception) {
    expectInspector(str_contains($exception->getMessage(), 'Pre-migration schema'), 'Unexpected missing baseline error.');
}

try {
    $inspector->unrecordedMigrationState($expected, ['tasks' => $mismatched['tasks']]);
    throw new RuntimeException('Mismatched unrecorded schema was accepted for recovery.');
} catch (RuntimeException $exception) {
    expectInspector(str_contains($exception->getMessage(), 'does not match'), 'Unexpected recovery mismatch error.');
}

$config = require __DIR__ . '/bootstrap.php';
$usersMigration = require dirname(__DIR__) . '/database/migrations/20261129_008_update_users_status_enum.php';
$database = connectToTestingDatabase($config);
$inspector->assertSchema($database, $usersMigration['schema']);

fwrite(STDOUT, "Migration schema inspector tests passed.\n");
