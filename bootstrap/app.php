<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use App\Core\Session;

define('BASE_PATH', dirname(__DIR__));

if (!function_exists('h')) {
    function h(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

require BASE_PATH . '/vendor/autoload.php';

// Load the matching environment file before any database connection is created.
$environment = $_ENV['APP_ENV'] ?? $_SERVER['APP_ENV'] ?? null;
if (!is_string($environment)) {
    $processEnvironment = getenv('APP_ENV');
    $environment = $processEnvironment === false ? null : $processEnvironment;
}
$environmentFile = $environment === 'testing' ? '.env.testing' : '.env';
$dotenv = Dotenv::createImmutable(BASE_PATH, $environmentFile);
$dotenv->safeLoad();

// Load configuration
$appConfig = require BASE_PATH . '/config/app.php';
$dbConfig = $appConfig['env'] === 'testing'
    ? require BASE_PATH . '/config/database.testing.php'
    : require BASE_PATH . '/config/database.php';

// Set timezone
date_default_timezone_set($appConfig['timezone']);

if (PHP_SAPI !== 'cli') {
    Session::start($appConfig['session']);
}

// Configure error reporting
error_reporting(E_ALL);
ini_set('display_errors', $appConfig['debug'] ? '1' : '0');
ini_set(
    'log_errors',
    '1'
);
ini_set(
    'error_log',
    BASE_PATH . '/storage/logs/php-error.log'
);

// Convert PHP errors to exceptions
set_error_handler(
    function (
        int $severity,
        string $message,
        string $file,
        int $line
    ): bool {
        if (!(error_reporting() & $severity)) {
            return false;
        }

        throw new ErrorException(
            $message,
            0,
            $severity,
            $file,
            $line
        );
    }
);

return [
    'app' => $appConfig,
    'database' => $dbConfig,
];
