<?php

declare(strict_types=1);

namespace App\Core;

class Request
{
    /** @var array<string, string> */
    private readonly array $routeParameters;

    public function __construct(
        private readonly string $method,
        private readonly string $uri,
        array $routeParameters = []
    ) {
        $this->routeParameters = $routeParameters;
    }

    public static function capture(): self
    {
        $method = strtoupper(
            $_SERVER['REQUEST_METHOD'] ?? 'GET'
        );

        $uri = $_SERVER['REQUEST_URI'] ?? '/';

        return new self($method, $uri);
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        $path = parse_url($this->uri, PHP_URL_PATH);

        if (!is_string($path) || $path === '') {
            return '/';
        }

        $normalized = '/' . trim($path, '/');

        return $normalized === '/' ? '/' : $normalized;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $_POST[$key] ?? $default;
    }

    public function route(string $key, mixed $default = null): mixed
    {
        return $this->routeParameters[$key] ?? $default;
    }

    /** @return array<string, string> */
    public function routeParameters(): array
    {
        return $this->routeParameters;
    }

    /** @param array<string, string> $routeParameters */
    public function withRouteParameters(array $routeParameters): self
    {
        return new self($this->method, $this->uri, $routeParameters);
    }
}
