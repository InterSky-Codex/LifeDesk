<?php

declare(strict_types=1);

namespace App\Validators;

use InvalidArgumentException;

final class DocumentValidator
{
    private const MAX_TITLE_LENGTH = 180;
    private const MAX_CONTENT_LENGTH = 100000;
    private const MAX_CATEGORY_LENGTH = 80;
    private const MAX_SEARCH_LENGTH = 100;
    private const MAX_PAGE = 1000000;

    /** @return array{title: string, content: string, category: ?string} */
    public function validate(array $input): array
    {
        $title = $this->requiredString($input['title'] ?? null, 'A document title is required.');
        if (mb_strlen($title, 'UTF-8') > self::MAX_TITLE_LENGTH) {
            throw new InvalidArgumentException('A document title may not exceed 180 characters.');
        }

        $content = $this->requiredString(
            $input['content'] ?? null,
            'Document content is required.',
            false
        );
        if (trim($content) === '') {
            throw new InvalidArgumentException('Document content is required.');
        }
        if (mb_strlen($content, 'UTF-8') > self::MAX_CONTENT_LENGTH) {
            throw new InvalidArgumentException('Document content may not exceed 100,000 characters.');
        }

        $category = $this->optionalString($input['category'] ?? null);
        if ($category !== null && mb_strlen($category, 'UTF-8') > self::MAX_CATEGORY_LENGTH) {
            throw new InvalidArgumentException('A document category may not exceed 80 characters.');
        }

        return [
            'title' => $title,
            'content' => $content,
            'category' => $category,
        ];
    }

    /**
     * @return array{search: ?string, category: ?string, uncategorized: bool, category_selection: string, page: int, offset: int}
     */
    public function validateListOptions(array $input): array
    {
        $search = $this->optionalString($input['search'] ?? null);
        if ($search !== null && mb_strlen($search, 'UTF-8') > self::MAX_SEARCH_LENGTH) {
            throw new InvalidArgumentException('A document search may not exceed 100 characters.');
        }

        $selection = $this->optionalString($input['category'] ?? null) ?? 'all';
        $category = null;
        $uncategorized = false;
        if ($selection === 'uncategorized') {
            $uncategorized = true;
        } elseif ($selection !== 'all') {
            if (!str_starts_with($selection, 'category:')) {
                throw new InvalidArgumentException('Invalid document category filter.');
            }
            $category = trim(substr($selection, strlen('category:')));
            if ($category === '' || mb_strlen($category, 'UTF-8') > self::MAX_CATEGORY_LENGTH) {
                throw new InvalidArgumentException('Invalid document category filter.');
            }
            $selection = 'category:' . $category;
        }

        $page = $this->boundedInteger($input['page'] ?? 1, 1, self::MAX_PAGE, 'Invalid document page.');

        return [
            'search' => $search,
            'category' => $category,
            'uncategorized' => $uncategorized,
            'category_selection' => $selection,
            'page' => $page,
            'offset' => ($page - 1) * 20,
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

        throw new InvalidArgumentException('Invalid document pin state.');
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

    private function optionalString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException('Invalid document category.');
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function boundedInteger(mixed $value, int $minimum, int $maximum, string $message): int
    {
        if (is_int($value)) {
            $integer = $value;
        } elseif (is_string($value) && preg_match('/^[0-9]{1,7}$/D', $value) === 1) {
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
