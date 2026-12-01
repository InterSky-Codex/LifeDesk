<?php

declare(strict_types=1);

$publicRoot = realpath(__DIR__ . '/public');

if ($publicRoot === false) {
    http_response_code(500);
    exit('Public directory not found.');
}

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uriPath = is_string($uriPath) ? rawurldecode($uriPath) : '/';

$requestedFile = realpath(
    $publicRoot . DIRECTORY_SEPARATOR . ltrim($uriPath, '/\\')
);

// Let PHP's built-in server serve existing public files directly.
// Only files inside the public directory are eligible.
if (
    $uriPath !== '/' &&
    $requestedFile !== false &&
    str_starts_with(
        $requestedFile,
        $publicRoot . DIRECTORY_SEPARATOR
    ) &&
    is_file($requestedFile)
) {
    return false;
}

// All application routes go through the existing front controller.
require $publicRoot . DIRECTORY_SEPARATOR . 'index.php';
