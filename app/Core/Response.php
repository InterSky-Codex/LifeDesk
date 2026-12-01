<?php

declare(strict_types=1);

namespace App\Core;

class Response
{
    public function __construct(
        private readonly string $content = '',
        private readonly int $statusCode = 200,
        private readonly array $headers = []
    ) {
    }

    public function send(): void
    {
        http_response_code($this->statusCode);

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        echo $this->content;
    }

    public function content(): string
    {
        return $this->content;
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    public function header(string $name): ?string
    {
        return $this->headers[$name] ?? null;
    }

    public static function html(
        string $content,
        int $statusCode = 200
    ): self {
        return new self(
            $content,
            $statusCode,
            ['Content-Type' => 'text/html; charset=UTF-8']
        );
    }

    public static function json(
        array $data,
        int $statusCode = 200
    ): self {
        return new self(
            json_encode(
                $data,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
            ),
            $statusCode,
            ['Content-Type' => 'application/json; charset=UTF-8']
        );
    }

    public static function redirect(string $location, int $statusCode = 302): self
    {
        return new self('', $statusCode, ['Location' => $location]);
    }

    public static function notFound(): self
    {
        return self::html(
            '<h1>404 - Page Not Found</h1>',
            404
        );
    }
}
