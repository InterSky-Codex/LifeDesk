<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LearningCategory;
use App\Validators\LearningCategoryValidator;
use DomainException;
use InvalidArgumentException;
use UnexpectedValueException;

final class LearningCategoryService
{
    public function __construct(
        private readonly LearningCategory $categories,
        private readonly LearningCategoryValidator $validator,
        private readonly AuthService $auth
    ) {
    }

    public function listPublic(): array
    {
        return $this->categories->allForPublic();
    }

    public function listForAdmin(): array
    {
        $this->requireAdministrator();

        return $this->categories->all();
    }

    public function findForAdminById(int|string $categoryId): ?array
    {
        $this->requireAdministrator();

        return $this->categories->findById($categoryId);
    }

    public function createForAdmin(array $input): int|string
    {
        $this->requireAdministrator();
        $category = $this->validator->validate(
            $input,
            fn (string $name, int|string|null $excludeId): bool => $this->categories->nameExists($name, $excludeId)
        );

        try {
            return $this->categories->create($category['name']);
        } catch (DomainException $exception) {
            throw new InvalidArgumentException('A category with this name already exists.', 0, $exception);
        }
    }

    public function updateForAdmin(int|string $categoryId, array $input): ?array
    {
        $this->requireAdministrator();
        $existing = $this->categories->findById($categoryId);
        if ($existing === null) {
            return null;
        }

        $category = $this->validator->validate(
            $input,
            fn (string $name, int|string|null $excludeId): bool => $this->categories->nameExists($name, $excludeId),
            $existing['id']
        );

        try {
            if (!$this->categories->update($existing['id'], $category['name'])) {
                return null;
            }
        } catch (DomainException $exception) {
            throw new InvalidArgumentException('A category with this name already exists.', 0, $exception);
        }

        return $this->categories->findById($existing['id']);
    }

    public function deleteForAdmin(int|string $categoryId): bool
    {
        $this->requireAdministrator();

        return $this->categories->delete($categoryId);
    }

    private function requireAdministrator(): array
    {
        $user = $this->auth->user();
        if ($user === null || ($user['role'] ?? null) !== 'administrator') {
            throw new DomainException('Administrator access is required.');
        }

        return $user;
    }
}
