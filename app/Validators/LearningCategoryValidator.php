<?php

declare(strict_types=1);

namespace App\Validators;

use App\Core\UnsignedBigIntId;
use InvalidArgumentException;
use UnexpectedValueException;

final class LearningCategoryValidator
{
    /**
     * The resolver receives the normalized name and the optional category ID
     * to exclude while checking an update.
     *
     * @param callable(string, int|string|null): bool $nameExists
     * @return array{name: string}
     */
    public function validate(
        array $input,
        callable $nameExists,
        int|string|null $excludeCategoryId = null
    ): array {
        $name = $this->requiredName($input['name'] ?? null);
        if (mb_strlen($name, 'UTF-8') > 100) {
            throw new InvalidArgumentException('A category name may not exceed 100 characters.');
        }

        if ($excludeCategoryId !== null) {
            $normalizedId = UnsignedBigIntId::normalize($excludeCategoryId);
            if ($normalizedId === null) {
                throw new InvalidArgumentException('Category ID is invalid.');
            }
            $excludeCategoryId = UnsignedBigIntId::toPhpValue($normalizedId);
        }

        $exists = $nameExists($name, $excludeCategoryId);
        if (!is_bool($exists)) {
            throw new UnexpectedValueException('Category name lookup returned an invalid result.');
        }
        if ($exists) {
            throw new InvalidArgumentException('A category with this name already exists.');
        }

        return ['name' => $name];
    }

    private function requiredName(mixed $value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException('A category name is required and must be valid text.');
        }

        $name = preg_replace('/[\p{Z}\s]+/u', ' ', trim($value));
        $name = is_string($name) ? trim($name) : null;
        if (!is_string($name) || $name === '') {
            throw new InvalidArgumentException('A category name is required.');
        }

        return $name;
    }
}
