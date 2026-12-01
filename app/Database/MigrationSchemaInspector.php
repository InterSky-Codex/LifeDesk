<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;

final class MigrationSchemaInspector
{
    public function tableSchema(PDO $database, string $table): ?array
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
            'SELECT kcu.CONSTRAINT_NAME, kcu.ORDINAL_POSITION, kcu.COLUMN_NAME,
                    kcu.REFERENCED_TABLE_NAME, kcu.REFERENCED_COLUMN_NAME,
                    rc.UPDATE_RULE, rc.DELETE_RULE
             FROM information_schema.KEY_COLUMN_USAGE kcu
             INNER JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
                ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
               AND rc.TABLE_NAME = kcu.TABLE_NAME
               AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
             WHERE kcu.CONSTRAINT_SCHEMA = DATABASE()
               AND kcu.TABLE_NAME = :table
               AND kcu.REFERENCED_TABLE_NAME IS NOT NULL
             ORDER BY kcu.CONSTRAINT_NAME, kcu.ORDINAL_POSITION'
        );
        $statement->execute(['table' => $table]);
        foreach ($statement as $foreignKey) {
            $name = $foreignKey['CONSTRAINT_NAME'];
            $foreignKeys[$name] ??= [
                'on_update' => $foreignKey['UPDATE_RULE'],
                'on_delete' => $foreignKey['DELETE_RULE'],
                'columns' => [],
            ];
            $foreignKeys[$name]['columns'][] = [
                'local_column' => $foreignKey['COLUMN_NAME'],
                'sequence' => (int) $foreignKey['ORDINAL_POSITION'],
                'referenced_table' => $foreignKey['REFERENCED_TABLE_NAME'],
                'referenced_column' => $foreignKey['REFERENCED_COLUMN_NAME'],
            ];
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

    /** @return list<string> */
    public function schemaDifferences(mixed $expected, mixed $actual, string $path = ''): array
    {
        if (!is_array($expected) || !is_array($actual)) {
            return $expected === $actual ? [] : [sprintf('%s expected %s, found %s', $path, $this->valueForError($expected), $this->valueForError($actual))];
        }

        $differences = [];
        foreach ($expected as $key => $value) {
            $childPath = $path === '' ? (string) $key : $path . '.' . $key;
            if (!array_key_exists($key, $actual)) {
                $differences[] = $childPath . ' is missing';
                continue;
            }
            $differences = [...$differences, ...$this->schemaDifferences($value, $actual[$key], $childPath)];
        }
        foreach ($actual as $key => $value) {
            if (!array_key_exists($key, $expected)) {
                $differences[] = ($path === '' ? (string) $key : $path . '.' . $key) . ' is unexpected';
            }
        }

        return $differences;
    }

    /** @param array<string, array> $expectedSchema */
    public function assertSchema(PDO $database, array $expectedSchema): void
    {
        foreach ($expectedSchema as $table => $expected) {
            $actual = $this->tableSchema($database, $table);
            if ($actual === null) {
                throw new RuntimeException("Expected table {$table} does not exist.");
            }
            $differences = $this->schemaDifferences($expected, $actual, $table);
            if ($differences !== []) {
                throw new RuntimeException("Schema for {$table} does not match its migration contract:\n - " . implode("\n - ", $differences));
            }
        }
    }

    /**
     * @param array<string, array> $expectedSchema
     * @param array<string, array|null> $actualTables
     */
    public function unrecordedMigrationState(
        array $expectedSchema,
        array $actualTables,
        ?array $beforeSchema = null
    ): string
    {
        if ($beforeSchema !== null) {
            if ($this->matchesSchema($expectedSchema, $actualTables)) {
                return 'recover';
            }

            foreach ($beforeSchema as $table => $expected) {
                $actual = $actualTables[$table] ?? null;
                if ($actual === null) {
                    throw new RuntimeException("Pre-migration schema for {$table} is missing.");
                }
                $differences = $this->schemaDifferences($expected, $actual, $table);
                if ($differences !== []) {
                    throw new RuntimeException(
                        "Pre-migration schema for {$table} does not match its contract:\n - "
                        . implode("\n - ", $differences)
                    );
                }
            }

            return 'apply';
        }

        $existingTables = [];
        $missingTables = [];

        foreach ($expectedSchema as $table => $expected) {
            $actual = $actualTables[$table] ?? null;
            if ($actual === null) {
                $missingTables[] = $table;
                continue;
            }

            $existingTables[] = $table;
            $differences = $this->schemaDifferences($expected, $actual, $table);
            if ($differences !== []) {
                throw new RuntimeException("Unrecorded migration schema for {$table} does not match its migration contract:\n - " . implode("\n - ", $differences));
            }
        }

        if ($existingTables !== [] && $missingTables !== []) {
            throw new RuntimeException('Unrecorded migration has partial schema state. Existing: ' . implode(', ', $existingTables) . '. Missing: ' . implode(', ', $missingTables) . '.');
        }

        return $existingTables === [] ? 'apply' : 'recover';
    }

    private function matchesSchema(array $expectedSchema, array $actualTables): bool
    {
        foreach ($expectedSchema as $table => $expected) {
            $actual = $actualTables[$table] ?? null;
            if ($actual === null || $this->schemaDifferences($expected, $actual, $table) !== []) {
                return false;
            }
        }

        return true;
    }

    private function valueForError(mixed $value): string
    {
        return $value === null ? 'null' : var_export($value, true);
    }
}
