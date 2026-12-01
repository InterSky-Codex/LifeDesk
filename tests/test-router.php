<?php

declare(strict_types=1);

use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectRouter(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$router = new Router();
$router->get('/status', static fn (Request $request): Response => Response::html('static'));
$router->get('/tasks/create', static fn (Request $request): Response => Response::html('create'));
$router->get('/tasks/{task}', static fn (Request $request): Response => Response::html((string) $request->route('task')));

$static = $router->dispatch(new Request('GET', '/status'));
expectRouter($static->statusCode() === 200 && $static->content() === 'static', 'Static route did not dispatch.');

$staticPrecedence = $router->dispatch(new Request('GET', '/tasks/create'));
expectRouter($staticPrecedence->content() === 'create', 'Static route did not take precedence over a dynamic route.');

$dynamic = $router->dispatch(new Request('GET', '/tasks/42'));
expectRouter($dynamic->statusCode() === 200 && $dynamic->content() === '42', 'Named route parameter did not reach the handler.');

$encoded = $router->dispatch(new Request('GET', '/tasks/weekly%20review'));
expectRouter($encoded->statusCode() === 200 && $encoded->content() === 'weekly review', 'URL-encoded route parameter was not decoded.');

$invalid = $router->dispatch(new Request('GET', '/tasks/%2F'));
expectRouter($invalid->statusCode() === 404, 'Encoded path separator was accepted as a route parameter.');

$malformed = $router->dispatch(new Request('GET', '/tasks/%ZZ'));
expectRouter($malformed->statusCode() === 404, 'Malformed URL encoding was accepted as a route parameter.');

try {
    $router->get('/tasks/{id}', static fn (Request $request): Response => Response::html('id'));
    throw new RuntimeException('Ambiguous dynamic route registration was accepted.');
} catch (RuntimeException $exception) {
    expectRouter(str_contains($exception->getMessage(), 'Ambiguous'), 'Unexpected dynamic collision error.');
}

try {
    $router->get('/invalid/{task-name}', static fn (Request $request): Response => Response::html('invalid'));
    throw new RuntimeException('Invalid parameter name was accepted.');
} catch (RuntimeException $exception) {
    expectRouter(str_contains($exception->getMessage(), 'Invalid route parameter'), 'Unexpected invalid parameter error.');
}

fwrite(STDOUT, "Router regression tests passed.\n");
