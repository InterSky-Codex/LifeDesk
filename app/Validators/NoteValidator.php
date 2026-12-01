<?php

declare(strict_types=1);

namespace App\Validators;

use InvalidArgumentException;

final class NoteValidator
{
    private const MAX_TITLE_LENGTH = 180;
    private const MAX_BODY_LENGTH = 100000;
    private const MAX_CATEGORY_LENGTH = 80;
    private const MAX_SEARCH_LENGTH = 100;
    private const MAX_PAGE = 1000000;
    private const MIN_PAGE_SIZE = 10;
    private const MAX_PAGE_SIZE = 100;

    /** @return array{title: string, body: string, category: ?string} */
    public function validate(array $input): array
    {
        $title = $this->requiredString($input['title'] ?? null, 'A note title is required.');
        if (mb_strlen($title, 'UTF-8') > self::MAX_TITLE_LENGTH) {
            throw new InvalidArgumentException('A note title may not exceed 180 characters.');
        }

        $body = $this->requiredString($input['body'] ?? null, 'A note body is required.', false);
        if (trim($body) === '') {
            throw new InvalidArgumentException('A note body is required.');
        }
        if (mb_strlen($body, 'UTF-8') > self::MAX_BODY_LENGTH) {
            throw new InvalidArgumentException('A note body may not exceed 100,000 characters.');
        }

        $category = $this->optionalString($input['category'] ?? null, 'Invalid note category.');
        if ($category !== null && mb_strlen($category, 'UTF-8') > self::MAX_CATEGORY_LENGTH) {
            throw new InvalidArgumentException('A note category may not exceed 80 characters.');
        }

        return [
            'title' => $title,
            'body' => $body,
            'category' => $category,
        ];
    }

    /**
     * @return array{search: ?string, category: ?string, sort: string, direction: string, page: int, page_size: int, offset: int}
     */
    public function validateListOptions(array $input): array
    {
        $search = $this->optionalString($input['search'] ?? null, 'Invalid note search query.');
        if ($search !== null && mb_strlen($search, 'UTF-8') > self::MAX_SEARCH_LENGTH) {
            throw new InvalidArgumentException('A note search query may not exceed 100 characters.');
        }

        $category = $this->optionalString($input['category'] ?? null, 'Invalid note category filter.');
        if ($category !== null && mb_strlen($category, 'UTF-8') > self::MAX_CATEGORY_LENGTH) {
            throw new InvalidArgumentException('A note category filter may not exceed 80 characters.');
        }

        $sort = $input['sort'] ?? 'updated_at';
        if (!is_string($sort) || !in_array($sort, ['updated_at', 'created_at'], true)) {
            throw new InvalidArgumentException('Invalid note sort field.');
        }

        $direction = $input['direction'] ?? 'desc';
        if (!is_string($direction) || !in_array($direction, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException('Invalid note sort direction.');
        }

        $page = $this->boundedInteger($input['page'] ?? 1, 1, self::MAX_PAGE, 'Invalid note page.');
        $pageSize = $this->boundedInteger(
            $input['page_size'] ?? 20,
            self::MIN_PAGE_SIZE,
            self::MAX_PAGE_SIZE,
            'Note page size must be between 10 and 100.'
        );

        return [
            'search' => $search,
            'category' => $category,
            'sort' => $sort,
            'direction' => $direction,
            'page' => $page,
            'page_size' => $pageSize,
            'offset' => ($page - 1) * $pageSize,
        ];
    }

    public function validatePinned(mixed $value): bool
    {
        if ($value === '1' || $value === 1) {
            return true;
        }
        if ($value === '0' || $value === 0) {
            return false;
        }

        throw new InvalidArgumentException('Invalid note pin state.');
    }

    private function requiredString(mixed $value, string $message, bool $trim = true): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException($message);
        }

        $value = $trim ? trim($value) : $value;
        if ($value === '') {
            throw new InvalidArgumentException($message);
        }

        return $value;
    }

    private function optionalString(mixed $value, string $message): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException($message);
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function boundedInteger(mixed $value, int $minimum, int $maximum, string $message): int
    {
        if (is_int($value)) {
            $integer = $value;
        } elseif (is_string($value) && preg_match('/^[0-9]{1,9}$/D', $value) === 1) {
            $integer = (int) $value;
        } else {
            throw new InvalidArgumentException($message);
        }

        if ($integer < $minimum || $integer > $maximum) {
            throw new InvalidArgumentException($message);
        }

        return $integer;
    }
}
