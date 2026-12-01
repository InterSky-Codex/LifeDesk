<?php

declare(strict_types=1);

use App\Core\Database;
use App\Database\MigrationSchemaInspector;
use App\Database\MigrationTarget;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script must run from the command line.\n");
    exit(1);
}

function tableSchema(PDO $database, string $table): ?array
{
    $statement = $database->prepare(
        'SELECT TABLE_TYPE, ENGINE, TABLE_COLLATION FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table'
    );
    $statement->execute(['table' => $table]);
    $tableInfo = $statement->fetch();

    if (!is_array($tableInfo)) {
        return null;
    }

    $columns = [];
    $statement = $database->prepare(
        'SELECT COLUMN_NAME, ORDINAL_POSITION, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA
         FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table
         ORDER BY ORDINAL_POSITION'
    );
    $statement->execute(['table' => $table]);
    foreach ($statement as $column) {
        $columns[$column['COLUMN_NAME']] = [
            'position' => (int) $column['ORDINAL_POSITION'], 'type' => $column['COLUMN_TYPE'],
            'nullable' => $column['IS_NULLABLE'], 'default' => $column['COLUMN_DEFAULT'], 'extra' => $column['EXTRA'],
        ];
    }

    $indexes = [];
    $statement = $database->prepare(
        'SELECT INDEX_NAME, NON_UNIQUE, INDEX_TYPE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART, COLLATION
         FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table
         ORDER BY INDEX_NAME, SEQ_IN_INDEX'
    );
    $statement->execute(['table' => $table]);
    foreach ($statement as $index) {
        $name = $index['INDEX_NAME'];
        $indexes[$name] ??= ['unique' => (int) $index['NON_UNIQUE'] === 0, 'type' => $index['INDEX_TYPE'], 'columns' => []];
        $indexes[$name]['columns'][] = [
            'name' => $index['COLUMN_NAME'], 'sequence' => (int) $index['SEQ_IN_INDEX'],
            'sub_part' => $index['SUB_PART'] === null ? null : (int) $index['SUB_PART'], 'collation' => $index['COLLATION'],
        ];
    }

    $constraints = [];
    $statement = $database->prepare(
        'SELECT tc.CONSTRAINT_NAME, tc.CONSTRAINT_TYPE, kcu.ORDINAL_POSITION, kcu.COLUMN_NAME
         FROM information_schema.TABLE_CONSTRAINTS tc
         LEFT JOIN information_schema.KEY_COLUMN_USAGE kcu
           ON kcu.CONSTRAINT_SCHEMA = tc.CONSTRAINT_SCHEMA AND kcu.TABLE_NAME = tc.TABLE_NAME
          AND kcu.CONSTRAINT_NAME = tc.CONSTRAINT_NAME
         WHERE tc.CONSTRAINT_SCHEMA = DATABASE() AND tc.TABLE_NAME = :table
         ORDER BY tc.CONSTRAINT_NAME, kcu.ORDINAL_POSITION'
    );
    $statement->execute(['table' => $table]);
    foreach ($statement as $constraint) {
        $name = $constraint['CONSTRAINT_NAME'];
        $constraints[$name] ??= ['type' => $constraint['CONSTRAINT_TYPE'], 'columns' => []];
        if ($constraint['COLUMN_NAME'] !== null) {
            $constraints[$name]['columns'][] = $constraint['COLUMN_NAME'];
        }
    }

    $foreignKeys = [];
    $statement = $database->prepare(
        'SELECT CONSTRAINT_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = :table ORDER BY CONSTRAINT_NAME'
    );
    $statement->execute(['table' => $table]);
    foreach ($statement as $foreignKey) {
        $foreignKeys[] = $foreignKey['CONSTRAINT_NAME'];
    }

    $checks = [];
    $statement = $database->prepare(
        'SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = :table AND CONSTRAINT_TYPE = :type
         ORDER BY CONSTRAINT_NAME'
    );
    $statement->execute(['table' => $table, 'type' => 'CHECK']);
    foreach ($statement as $check) {
        $checks[] = $check['CONSTRAINT_NAME'];
    }

    return [
        'table' => ['type' => $tableInfo['TABLE_TYPE'], 'engine' => $tableInfo['ENGINE'], 'collation' => $tableInfo['TABLE_COLLATION']],
        'columns' => $columns, 'indexes' => $indexes, 'constraints' => $constraints,
        'foreign_keys' => $foreignKeys, 'checks' => $checks,
    ];
}

function schemaDifferences(mixed $expected, mixed $actual, string $path = ''): array
{
    if (!is_array($expected) || !is_array($actual)) {
        return $expected === $actual ? [] : [sprintf('%s expected %s, found %s', $path, valueForError($expected), valueForError($actual))];
    }

    $differences = [];
    foreach ($expected as $key => $value) {
        $childPath = $path === '' ? (string) $key : $path . '.' . $key;
        if (!array_key_exists($key, $actual)) {
            $differences[] = $childPath . ' is missing';
            continue;
        }
        $differences = [...$differences, ...schemaDifferences($value, $actual[$key], $childPath)];
    }
    foreach ($actual as $key => $value) {
        if (!array_key_exists($key, $expected)) {
            $differences[] = ($path === '' ? (string) $key : $path . '.' . $key) . ' is unexpected';
        }
    }

    return $differences;
}

function valueForError(mixed $value): string
{
    return $value === null ? 'null' : var_export($value, true);
}

function assertSchema(PDO $database, array $expectedSchema): void
{
    foreach ($expectedSchema as $table => $expected) {
        $actual = tableSchema($database, $table);
        if ($actual === null) {
            throw new RuntimeException("Expected table {$table} does not exist.");
        }
        $differences = schemaDifferences($expected, $actual, $table);
        if ($differences !== []) {
            throw new RuntimeException("Schema for {$table} does not match its migration contract:\n - " . implode("\n - ", $differences));
        }
    }
}

$ledgerSchema = [
    'migrations' => [
        'table' => ['type' => 'BASE TABLE', 'engine' => 'InnoDB', 'collation' => 'utf8mb4_0900_ai_ci'],
        'columns' => [
            'id' => ['position' => 1, 'type' => 'bigint unsigned', 'nullable' => 'NO', 'default' => null, 'extra' => 'auto_increment'],
            'migration' => ['position' => 2, 'type' => 'varchar(255)', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'batch' => ['position' => 3, 'type' => 'int unsigned', 'nullable' => 'NO', 'default' => null, 'extra' => ''],
            'applied_at' => ['position' => 4, 'type' => 'timestamp', 'nullable' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'DEFAULT_GENERATED'],
        ],
        'indexes' => [
            'PRIMARY' => ['unique' => true, 'type' => 'BTREE', 'columns' => [['name' => 'id', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A']]],
            'migrations_migration_unique' => ['unique' => true, 'type' => 'BTREE', 'columns' => [['name' => 'migration', 'sequence' => 1, 'sub_part' => null, 'collation' => 'A']]],
        ],
        'constraints' => [
            'PRIMARY' => ['type' => 'PRIMARY KEY', 'columns' => ['id']],
            'migrations_migration_unique' => ['type' => 'UNIQUE', 'columns' => ['migration']],
        ],
        'foreign_keys' => [], 'checks' => [],
    ],
];

$config = require dirname(__DIR__) . '/bootstrap/app.php';
$allowDevelopmentDatabase = in_array('--allow-development-database', $argv, true);
$expectedDatabase = MigrationTarget::resolve(
    (string) ($config['app']['env'] ?? ''),
    (string) ($config['database']['database'] ?? ''),
    $allowDevelopmentDatabase
);
$database = Database::connection($config['database']);
if ($database->query('SELECT DATABASE()')->fetchColumn() !== $expectedDatabase) {
    throw new RuntimeException("Connected database is not {$expectedDatabase}.");
}
$inspector = new MigrationSchemaInspector();

if ($inspector->tableSchema($database, 'migrations') === null) {
    $database->exec(
        'CREATE TABLE migrations (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            migration VARCHAR(255) NOT NULL,
            batch INT UNSIGNED NOT NULL,
            applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY migrations_migration_unique (migration)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci'
    );
}
$inspector->assertSchema($database, $ledgerSchema);

$applied = $database->query('SELECT migration FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
$batch = (int) $database->query('SELECT COALESCE(MAX(batch), 0) + 1 FROM migrations')->fetchColumn();
$files = glob(__DIR__ . '/migrations/*.php') ?: [];
sort($files, SORT_STRING);

foreach ($files as $file) {
    $migration = require $file;
    if (!is_array($migration) || !is_string($migration['name'] ?? null) || !is_array($migration['schema'] ?? null) || !is_callable($migration['up'] ?? null)) {
        throw new RuntimeException('Invalid migration file: ' . basename($file));
    }
    if (in_array($migration['name'], $applied, true)) {
        continue;
    }

    $actualTables = [];
    foreach ($migration['schema'] as $table => $expectedSchema) {
        $actualTables[$table] = $inspector->tableSchema($database, $table);
    }

    $state = $inspector->unrecordedMigrationState(
        $migration['schema'],
        $actualTables,
        $migration['before_schema'] ?? null
    );
    if ($state === 'apply') {
        $migration['up']($database);
        $inspector->assertSchema($database, $migration['schema']);
        $status = 'Applied';
    } else {
        $inspector->assertSchema($database, $migration['schema']);
        $status = 'Recovered';
    }

    $statement = $database->prepare('INSERT INTO migrations (migration, batch) VALUES (:migration, :batch)');
    $statement->execute(['migration' => $migration['name'], 'batch' => $batch]);
    fwrite(STDOUT, "{$status} {$migration['name']}\n");
}
