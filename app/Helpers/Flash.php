<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Core\Session;

final class Flash
{
    public static function put(string $key, mixed $value): void
    {
        Session::put('flash_' . $key, $value);
    }

    public static function pull(string $key, mixed $default = null): mixed
    {
        $key = 'flash_' . $key;
        $value = Session::get($key, $default);
        Session::forget($key);

        return $value;
    }
}
