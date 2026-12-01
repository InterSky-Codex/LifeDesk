<?php

declare(strict_types=1);

namespace App\Validators;

use DateTimeImmutable;
use InvalidArgumentException;

final class TaskValidator
{
    public const STATUSES = ['todo', 'in_progress', 'completed'];
    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    /** @return array{title: string, description: ?string, status: string, priority: string, due_date: ?string, category: ?string} */
    public function validate(array $input): array
    {
        $title = $this->nullableString($input['title'] ?? null);
        if ($title === null || $title === '') {
            throw new InvalidArgumentException('A task title is required.');
        }
        if (mb_strlen($title, 'UTF-8') > 180) {
            throw new InvalidArgumentException('A task title may not exceed 180 characters.');
        }

        $description = $this->nullableString($input['description'] ?? null);
        if ($description !== null && mb_strlen($description, 'UTF-8') > 10000) {
            throw new InvalidArgumentException('A task description may not exceed 10,000 characters.');
        }

        $category = $this->nullableString($input['category'] ?? null);
        if ($category !== null && mb_strlen($category, 'UTF-8') > 80) {
            throw new InvalidArgumentException('A task category may not exceed 80 characters.');
        }

        $status = $this->enumValue($input['status'] ?? 'todo', self::STATUSES, 'status');
        $priority = $this->enumValue($input['priority'] ?? 'medium', self::PRIORITIES, 'priority');

        return [
            'title' => $title,
            'description' => $description,
            'status' => $status,
            'priority' => $priority,
            'due_date' => $this->dateValue($input['due_date'] ?? null),
            'category' => $category,
        ];
    }

    public function validateStatus(?string $status): ?string
    {
        return $status === null ? null : $this->enumValue($status, self::STATUSES, 'status');
    }

    public function validatePriority(?string $priority): ?string
    {
        return $priority === null ? null : $this->enumValue($priority, self::PRIORITIES, 'priority');
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('Task fields must be strings.');
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /** @param list<string> $allowed */
    private function enumValue(mixed $value, array $allowed, string $field): string
    {
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            throw new InvalidArgumentException(sprintf('Invalid task %s.', $field));
        }

        return $value;
    }

    private function dateValue(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('Invalid task due date.');
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('Invalid task due date.');
        }

        return $value;
    }
}
