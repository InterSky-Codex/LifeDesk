<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;

final class AdminMiddleware
{
    private ?array $currentUser = null;

    public function __construct(private readonly AuthService $auth)
    {
    }

    public function auth(): AuthService
    {
        return $this->auth;
    }

    public function currentUser(): ?array
    {
        return $this->currentUser;
    }

    public function handle(Request $request, callable $next): Response
    {
        $user = $this->auth->user();

        if ($user === null) {
            $this->currentUser = null;
            return Response::redirect('/login');
        }

        if (($user['role'] ?? null) !== 'administrator') {
            $this->currentUser = null;
            return Response::html('Forbidden.', 403);
        }

        $this->currentUser = $user;

        try {
            $response = $next($request);
        } finally {
            $this->currentUser = null;
        }

        if (!$response instanceof Response) {
            throw new \RuntimeException('Route handler must return a response.');
        }

        return $response;
    }
}
