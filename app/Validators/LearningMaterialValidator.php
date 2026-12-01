<?php

declare(strict_types=1);

namespace App\Validators;

use App\Core\UnsignedBigIntId;
use App\Helpers\LearningSlug;
use InvalidArgumentException;

final class LearningMaterialValidator
{
    public const TYPES = ['article', 'youtube', 'external_resource'];
    public const STATUSES = ['draft', 'published'];

    private const MAX_SEARCH_LENGTH = 100;
    private const MAX_ARTICLE_LENGTH = 100000;
    private const MAX_PAGE = 1000000;
    private const MIN_PAGE_SIZE = 10;
    private const MAX_PAGE_SIZE = 100;

    private readonly LearningSlug $slugs;

    public function __construct()
    {
        $this->slugs = new LearningSlug();
    }

    /**
     * @param array<string, mixed>|null $existingMaterial
     * @return array{
     *     category_id: int|string|null,
     *     type: string,
     *     status: string,
     *     title: string,
     *     slug: string,
     *     description: string,
     *     article_content: ?string,
     *     source_url: ?string,
     *     youtube_video_id: ?string
     * }
     */
    public function validate(array $input, ?array $existingMaterial = null): array
    {
        $type = $this->enumValue($input['type'] ?? null, self::TYPES, 'material type');
        $status = array_key_exists('status', $input)
            ? $this->validateStatus($input['status'])
            : 'draft';
        $title = $this->requiredPlainText($input['title'] ?? null, 'A material title is required.');
        if (mb_strlen($title, 'UTF-8') > 180) {
            throw new InvalidArgumentException('A material title may not exceed 180 characters.');
        }

        $description = $this->requiredPlainText(
            $input['description'] ?? null,
            'A material description is required.'
        );
        if (mb_strlen($description, 'UTF-8') > 500) {
            throw new InvalidArgumentException('A material description may not exceed 500 characters.');
        }

        $slug = $this->slug($input, $title, $existingMaterial);
        $categoryId = $this->optionalId($input['category_id'] ?? null);

        $articleContent = $this->optionalPlainText($input['article_content'] ?? null, 'Article content');
        $sourceUrl = $this->optionalString($input['source_url'] ?? null, 'Source URL');
        $youtubeVideoId = $this->optionalString($input['youtube_video_id'] ?? null, 'YouTube video ID');

        if ($type === 'article') {
            $articleContent = $this->requiredArticleContent($input['article_content'] ?? null);
            if ($sourceUrl !== null || $youtubeVideoId !== null) {
                throw new InvalidArgumentException('Articles cannot include a source URL or YouTube video ID.');
            }
        } elseif ($type === 'youtube') {
            if ($articleContent !== null) {
                throw new InvalidArgumentException('YouTube materials cannot include article content.');
            }
            $sourceUrl = $this->requiredUrl($sourceUrl, 'A YouTube URL is required.');
            $youtubeVideoId = $this->requiredYouTubeId($youtubeVideoId);
            if ($this->youtubeVideoIdFromUrl($sourceUrl) !== $youtubeVideoId) {
                throw new InvalidArgumentException('The YouTube URL and video ID do not match.');
            }
        } else {
            if ($articleContent !== null || $youtubeVideoId !== null) {
                throw new InvalidArgumentException('External resources cannot include article content or a YouTube video ID.');
            }
            $sourceUrl = $this->requiredUrl($sourceUrl, 'An external resource URL is required.');
            $this->validateHttpUrl($sourceUrl);
        }

        return [
            'category_id' => $categoryId,
            'type' => $type,
            'status' => $status,
            'title' => $title,
            'slug' => $slug,
            'description' => $description,
            'article_content' => $articleContent,
            'source_url' => $sourceUrl,
            'youtube_video_id' => $youtubeVideoId,
        ];
    }

    public function validateStatus(mixed $status): string
    {
        return $this->enumValue($status, self::STATUSES, 'publication status');
    }

    /**
     * @return array{search: ?string, type: ?string, category_id: int|string|null, page: int, page_size: int, offset: int}
     */
    public function validatePublicListOptions(array $input): array
    {
        if (array_key_exists('status', $input)) {
            throw new InvalidArgumentException('Public material listings cannot filter by publication status.');
        }

        return $this->listOptions($input);
    }

    /**
     * @return array{search: ?string, type: ?string, category_id: int|string|null, status: ?string, page: int, page_size: int, offset: int}
     */
    public function validateAdminListOptions(array $input): array
    {
        return [
            ...$this->listOptions($input),
            'status' => $this->optionalEnum($input['status'] ?? null, self::STATUSES, 'publication status filter'),
        ];
    }

    private function slug(array $input, string $title, ?array $existingMaterial): string
    {
        if (
            $existingMaterial !== null
            && is_string($existingMaterial['title'] ?? null)
            && $existingMaterial['title'] === $title
        ) {
            return $this->slugs->validate($existingMaterial['slug'] ?? null);
        }

        $value = $input['slug'] ?? null;
        if ($value === null || $value === '') {
            return $this->slugs->fromTitle($title);
        }

        return $this->slugs->validate($value);
    }

    private function requiredArticleContent(mixed $value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || trim($value) === '') {
            throw new InvalidArgumentException('Article content is required.');
        }
        if (mb_strlen($value, 'UTF-8') > self::MAX_ARTICLE_LENGTH) {
            throw new InvalidArgumentException('Article content may not exceed 100,000 characters.');
        }
        if ($this->containsHtmlMarkup($value)) {
            throw new InvalidArgumentException('Article content must be plain text without HTML markup.');
        }

        return $value;
    }

    private function requiredPlainText(mixed $value, string $message): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException($message);
        }

        $value = trim($value);
        if ($value === '') {
            throw new InvalidArgumentException($message);
        }
        if ($this->containsHtmlMarkup($value)) {
            throw new InvalidArgumentException('Material text fields must not contain HTML markup.');
        }

        return $value;
    }

    private function optionalPlainText(mixed $value, string $field): ?string
    {
        $value = $this->optionalString($value, $field);
        if ($value !== null && $this->containsHtmlMarkup($value)) {
            throw new InvalidArgumentException($field . ' must not contain HTML markup.');
        }

        return $value;
    }

    private function optionalString(mixed $value, string $field): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException($field . ' must be valid text.');
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function requiredUrl(?string $value, string $message): string
    {
        if ($value === null) {
            throw new InvalidArgumentException($message);
        }

        return $value;
    }

    private function validateHttpUrl(string $url): array
    {
        if (
            strlen($url) > 2048
            || str_contains($url, '\\')
            || preg_match('/[\x00-\x20\x7f]/', $url) === 1
            || filter_var($url, FILTER_VALIDATE_URL) === false
        ) {
            throw new InvalidArgumentException('The source URL is invalid.');
        }

        $parts = parse_url($url);
        if (
            !is_array($parts)
            || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            || !is_string($parts['host'] ?? null)
            || $parts['host'] === ''
            || isset($parts['user'])
            || isset($parts['pass'])
        ) {
            throw new InvalidArgumentException('The source URL must use HTTP or HTTPS and a valid host.');
        }

        return $parts;
    }

    private function youtubeVideoIdFromUrl(string $url): string
    {
        $parts = $this->validateHttpUrl($url);
        $host = strtolower($parts['host']);
        $path = $parts['path'] ?? '';
        $scheme = strtolower($parts['scheme']);
        $port = $parts['port'] ?? null;
        if (
            !in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be'], true)
            || ($port !== null && !(($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443)))
        ) {
            throw new InvalidArgumentException('The URL must use a supported official YouTube domain.');
        }

        $videoId = null;
        if ($host === 'youtu.be') {
            $segments = explode('/', trim($path, '/'));
            if (count($segments) === 1) {
                $videoId = $segments[0];
            }
        } elseif ($path === '/watch') {
            $query = (string) ($parts['query'] ?? '');
            preg_match_all('/(?:\A|&)v=[^&]*/', $query, $matches);
            parse_str($query, $parameters);
            if (count($matches[0]) === 1 && is_string($parameters['v'] ?? null)) {
                $videoId = $parameters['v'];
            }
        } elseif (preg_match('~\A/(?:embed|shorts)/([A-Za-z0-9_-]{11})\z~D', $path, $matches) === 1) {
            $videoId = $matches[1];
        }

        if (!is_string($videoId) || preg_match('/\A[A-Za-z0-9_-]{11}\z/D', $videoId) !== 1) {
            throw new InvalidArgumentException('The YouTube URL does not contain a valid video ID.');
        }

        return $videoId;
    }

    private function requiredYouTubeId(?string $value): string
    {
        if ($value === null || preg_match('/\A[A-Za-z0-9_-]{11}\z/D', $value) !== 1) {
            throw new InvalidArgumentException('A valid 11-character YouTube video ID is required.');
        }

        return $value;
    }

    private function containsHtmlMarkup(string $value): bool
    {
        return preg_match('/(?:<!--|<!DOCTYPE\b|<\/?[a-z][^>]*+>)/i', $value) === 1;
    }

    /** @param list<string> $allowed */
    private function enumValue(mixed $value, array $allowed, string $label): string
    {
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            throw new InvalidArgumentException('Invalid ' . $label . '.');
        }

        return $value;
    }

    /** @param list<string> $allowed */
    private function optionalEnum(mixed $value, array $allowed, string $label): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $this->enumValue($value, $allowed, $label);
    }

    private function optionalId(mixed $value): int|string|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        $normalized = UnsignedBigIntId::normalize($value);
        if ($normalized === null) {
            throw new InvalidArgumentException('Category ID is invalid.');
        }

        return UnsignedBigIntId::toPhpValue($normalized);
    }

    /** @return array{search: ?string, type: ?string, category_id: int|string|null, page: int, page_size: int, offset: int} */
    private function listOptions(array $input): array
    {
        $search = $this->optionalString($input['search'] ?? null, 'Search query');
        if ($search !== null && mb_strlen($search, 'UTF-8') > self::MAX_SEARCH_LENGTH) {
            throw new InvalidArgumentException('A material search may not exceed 100 characters.');
        }

        $type = $this->optionalEnum($input['type'] ?? null, self::TYPES, 'material type filter');
        $categoryId = $this->optionalId($input['category_id'] ?? null);
        $page = $this->boundedInteger($input['page'] ?? 1, 1, self::MAX_PAGE, 'Invalid material page.');
        $pageSize = $this->boundedInteger(
            $input['page_size'] ?? 20,
            self::MIN_PAGE_SIZE,
            self::MAX_PAGE_SIZE,
            'Material page size must be between 10 and 100.'
        );

        return [
            'search' => $search,
            'type' => $type,
            'category_id' => $categoryId,
            'page' => $page,
            'page_size' => $pageSize,
            'offset' => ($page - 1) * $pageSize,
        ];
    }

    private function boundedInteger(mixed $value, int $minimum, int $maximum, string $message): int
    {
        if (is_int($value)) {
            $integer = $value;
        } elseif (is_string($value) && preg_match('/\A[0-9]{1,9}\z/D', $value) === 1) {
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
