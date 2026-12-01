<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Session;
use App\Core\UnsignedBigIntId;
use App\Helpers\Csrf;
use App\Models\User;
use UnexpectedValueException;

class AuthService
{
    private const SESSION_USER_KEY = 'auth_user_id';

    public function __construct(private readonly User $users)
    {
    }

    public function attempt(string $email, string $password): bool
    {
        $email = strtolower(trim($email));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            return false;
        }

        $user = $this->users->findByEmail($email);

        if ($user === null
            || $user['status'] !== 'active'
            || !password_verify($password, $user['password_hash'])) {
            return false;
        }

        $userId = UnsignedBigIntId::normalize($user['id'] ?? null);
        if ($userId === null) {
            throw new UnexpectedValueException('The authenticated user ID is invalid.');
        }

        Session::regenerate();
        Session::put(self::SESSION_USER_KEY, $userId);
        Csrf::regenerate();

        return true;
    }

    public function user(): ?array
    {
        $id = UnsignedBigIntId::normalize(Session::get(self::SESSION_USER_KEY));
        if ($id === null) {
            Session::forget(self::SESSION_USER_KEY);
            return null;
        }

        $user = $this->users->findActiveById($id);

        if ($user === null) {
            Session::forget(self::SESSION_USER_KEY);
        }

        return $user;
    }

    public function logout(): void
    {
        Session::destroy();
    }
}
