<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

$config = [];

try {
    $config = require dirname(__DIR__) . '/bootstrap/app.php';

    $router = new Router();

    $registerRoutes = require dirname(__DIR__) . '/routes/web.php';
    $registerRoutes($router, $config);

    $request = Request::capture();

    $response = $router->dispatch($request);

    $response->send();
} catch (Throwable $exception) {
    error_log(sprintf(
        '[LifeDesk] %s in %s:%d',
        $exception->getMessage(),
        $exception->getFile(),
        $exception->getLine()
    ));

    $debug = $config['app']['debug'] ?? false;

    if ($debug) {
        $message = htmlspecialchars(
            $exception->getMessage(),
            ENT_QUOTES,
            'UTF-8'
        );

        Response::html(
            '<h1>Application Error</h1><pre>' . $message . '</pre>',
            500
        )->send();
    } else {
        Response::html(
            '<h1>Something went wrong.</h1>',
            500
        )->send();
    }
}
