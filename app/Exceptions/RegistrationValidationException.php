<?php

declare(strict_types=1);

namespace App\Exceptions;

use InvalidArgumentException;
use Throwable;

final class RegistrationValidationException extends InvalidArgumentException
{
    /** @param array<string, string> $errors */
    public function __construct(
        private readonly array $errors,
        string $message = 'Registration validation failed.',
        int $code = 0,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
