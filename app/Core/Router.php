<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

class Router
{
    private array $routes = [];

    private array $dynamicRoutes = [];

    public function get(
        string $path,
        callable $handler,
        array $middleware = []
    ): void
    {
        $this->addRoute('GET', $path, $handler, $middleware);
    }

    public function post(
        string $path,
        callable $handler,
        array $middleware = []
    ): void
    {
        $this->addRoute('POST', $path, $handler, $middleware);
    }

    private function addRoute(
        string $method,
        string $path,
        callable $handler,
        array $middleware
    ): void {
        $normalizedPath = $this->normalizePath($path);

        $definition = [
            'handler' => $handler,
            'middleware' => $middleware,
        ];

        if (!str_contains($normalizedPath, '{') && !str_contains($normalizedPath, '}')) {
            if (isset($this->routes[$method][$normalizedPath])) {
                throw new RuntimeException(sprintf('Duplicate %s route: %s', $method, $normalizedPath));
            }

            $this->routes[$method][$normalizedPath] = $definition;

            return;
        }

        [$regex, $signature] = $this->compileDynamicPath($normalizedPath);

        foreach ($this->dynamicRoutes[$method] ?? [] as $route) {
            if ($route['signature'] === $signature) {
                throw new RuntimeException(sprintf('Ambiguous %s dynamic route: %s', $method, $normalizedPath));
            }
        }

        $this->dynamicRoutes[$method][] = [
            ...$definition,
            'path' => $normalizedPath,
            'regex' => $regex,
            'signature' => $signature,
        ];
    }

    public function dispatch(Request $request): Response
    {
        $method = $request->method();
        $path = $request->path();

        $route = $this->routes[$method][$path] ?? null;
        $parameters = [];

        if ($route === null) {
            [$route, $parameters] = $this->dynamicRoute($method, $path);
        }

        if ($route === null) {
            return Response::notFound();
        }

        $request = $request->withRouteParameters($parameters);
        $handler = $route['handler'];

        foreach (array_reverse($route['middleware']) as $middleware) {
            if (!is_object($middleware) || !method_exists($middleware, 'handle')) {
                throw new RuntimeException('Route middleware must define handle().');
            }

            $next = $handler;
            $handler = static fn (Request $request): Response => $middleware->handle(
                $request,
                $next
            );
        }

        $response = $handler($request);

        if (!$response instanceof Response) {
            throw new RuntimeException(
                'Route handler must return an instance of Response.'
            );
        }

        return $response;
    }

    private function normalizePath(string $path): string
    {
        $normalized = '/' . trim($path, '/');

        return $normalized === '/' ? '/' : $normalized;
    }

    /** @return array{0: string, 1: string} */
    private function compileDynamicPath(string $path): array
    {
        $segments = explode('/', ltrim($path, '/'));
        $names = [];
        $regexSegments = [];
        $signatureSegments = [];

        foreach ($segments as $segment) {
            if (preg_match('/^\{([A-Za-z][A-Za-z0-9_]*)\}$/', $segment, $matches) === 1) {
                $name = $matches[1];

                if (isset($names[$name])) {
                    throw new RuntimeException(sprintf('Duplicate route parameter "%s" in %s', $name, $path));
                }

                $names[$name] = true;
                $regexSegments[] = '(?P<' . $name . '>[^/]+)';
                $signatureSegments[] = '{}';

                continue;
            }

            if (str_contains($segment, '{') || str_contains($segment, '}')) {
                throw new RuntimeException(sprintf('Invalid route parameter syntax in %s', $path));
            }

            $regexSegments[] = preg_quote($segment, '#');
            $signatureSegments[] = $segment;
        }

        if ($names === []) {
            throw new RuntimeException(sprintf('Invalid dynamic route: %s', $path));
        }

        return ['#^/' . implode('/', $regexSegments) . '$#D', '/' . implode('/', $signatureSegments)];
    }

    /** @return array{0: array|null, 1: array<string, string>} */
    private function dynamicRoute(string $method, string $path): array
    {
        foreach ($this->dynamicRoutes[$method] ?? [] as $route) {
            if (preg_match($route['regex'], $path, $matches) !== 1) {
                continue;
            }

            $parameters = [];

            foreach ($matches as $name => $value) {
                if (!is_string($name)) {
                    continue;
                }

                $decoded = $this->decodeRouteParameter($value);

                if ($decoded === null) {
                    return [null, []];
                }

                $parameters[$name] = $decoded;
            }

            return [$route, $parameters];
        }

        return [null, []];
    }

    private function decodeRouteParameter(string $value): ?string
    {
        if (preg_match('/%(?![0-9A-Fa-f]{2})/', $value) === 1) {
            return null;
        }

        $decoded = rawurldecode($value);

        if ($decoded === '' || str_contains($decoded, '/') || str_contains($decoded, '\\') || preg_match('/[\x00-\x1F\x7F]/', $decoded) === 1) {
            return null;
        }

        return $decoded;
    }
}
