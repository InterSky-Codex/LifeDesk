<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;

class AuthMiddleware
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        if ($this->auth->user() === null) {
            return Response::redirect('/login');
        }

        $response = $next($request);

        if (!$response instanceof Response) {
            throw new \RuntimeException('Route handler must return a response.');
        }

        return $response;
    }
}
