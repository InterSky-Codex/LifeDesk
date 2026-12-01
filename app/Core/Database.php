<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

class Database
{
    private const TESTING_ENVIRONMENT = 'testing';
    private const TESTING_DATABASE = 'lifedesk_testing';

    private static ?PDO $connection = null;
    private static ?string $connectedDatabase = null;
    private static ?string $connectedEnvironment = null;

    public static function connection(array $config): PDO
    {
        $environment = self::applicationEnvironment();
        $database = $config['database'] ?? null;

        if (!is_string($database) || $database === '') {
            throw new RuntimeException('Database name is not configured.');
        }

        if ($environment === self::TESTING_ENVIRONMENT && $database !== self::TESTING_DATABASE) {
            throw new RuntimeException('Testing environment may connect only to the isolated testing database.');
        }

        if ($environment === self::TESTING_ENVIRONMENT && ($config['host'] ?? null) !== '127.0.0.1') {
            throw new RuntimeException('Testing environment may connect only to the local database host.');
        }

        if ($database === self::TESTING_DATABASE && $environment !== self::TESTING_ENVIRONMENT) {
            throw new RuntimeException('The isolated testing database requires the testing environment.');
        }

        if (self::$connection instanceof PDO) {
            if (self::$connectedDatabase !== $database || self::$connectedEnvironment !== $environment) {
                throw new RuntimeException('Database connection was already initialized with a different target.');
            }

            return self::$connection;
        }

        if (($config['driver'] ?? '') !== 'mysql') {
            throw new RuntimeException(
                'Unsupported database driver.'
            );
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $config['host'],
            $config['port'],
            $config['database'],
            $config['charset']
        );

        try {
            $connection = new PDO(
                $dsn,
                $config['username'],
                $config['password'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_PERSISTENT => false,
                ]
            );

            if ($environment === self::TESTING_ENVIRONMENT) {
                $connectedDatabase = $connection->query('SELECT DATABASE()')->fetchColumn();
                if ($connectedDatabase !== self::TESTING_DATABASE) {
                    throw new RuntimeException('Connected database does not match the isolated testing database.');
                }
            }

            self::$connection = $connection;
            self::$connectedDatabase = $database;
            self::$connectedEnvironment = $environment;

            return self::$connection;

        } catch (PDOException $exception) {
            error_log(
                'Database connection failed: ' . $exception->getMessage()
            );

            throw new RuntimeException(
                'Unable to connect to the database.',
                0,
                $exception
            );
        }
    }

    private static function applicationEnvironment(): ?string
    {
        $environment = $_ENV['APP_ENV'] ?? $_SERVER['APP_ENV'] ?? null;
        if (!is_string($environment)) {
            $processEnvironment = getenv('APP_ENV');
            $environment = $processEnvironment === false ? null : $processEnvironment;
        }

        return is_string($environment) ? $environment : null;
    }
}