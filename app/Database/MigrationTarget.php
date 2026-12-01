<?php

declare(strict_types=1);

namespace App\Database;

use RuntimeException;

final class MigrationTarget
{
    private const TESTING_ENVIRONMENT = 'testing';
    private const TESTING_DATABASE = 'lifedesk_testing';
    private const DEVELOPMENT_ENVIRONMENT = 'local';
    private const DEVELOPMENT_DATABASE = 'lifedesk';

    public static function resolve(
        string $environment,
        string $configuredDatabase,
        bool $allowDevelopmentDatabase
    ): string {
        if ($environment === self::TESTING_ENVIRONMENT) {
            if ($configuredDatabase !== self::TESTING_DATABASE) {
                throw new RuntimeException('Testing migrations may target only lifedesk_testing.');
            }

            return self::TESTING_DATABASE;
        }

        if ($environment !== self::DEVELOPMENT_ENVIRONMENT
            || !$allowDevelopmentDatabase
            || $configuredDatabase !== self::DEVELOPMENT_DATABASE) {
            throw new RuntimeException(
                'Development migrations require APP_ENV=local, the lifedesk target, and --allow-development-database.'
            );
        }

        return self::DEVELOPMENT_DATABASE;
    }
}
