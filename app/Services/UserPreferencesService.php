<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\UserPreferences;
use DateTimeZone;
use InvalidArgumentException;
use UnexpectedValueException;

final class UserPreferencesService
{
    private const THEMES = ['system', 'light', 'dark'];
    private const EXPLICIT_THEMES = ['light', 'dark'];
    private const DATE_FORMATS = ['dmy', 'mdy', 'iso'];
    private const TIME_FORMATS = ['12h', '24h'];
    private const LANDING_PAGES = ['dashboard', 'tasks'];

    public function __construct(private readonly UserPreferences $preferences)
    {
    }

    public static function defaults(): array
    {
        return [
            'theme' => 'system',
            'timezone' => 'Asia/Jakarta',
            'date_format' => 'dmy',
            'time_format' => '24h',
            'landing_page' => 'dashboard',
        ];
    }

    public static function timezones(): array
    {
        return DateTimeZone::listIdentifiers();
    }

    public function forUser(int|string $userId): array
    {
        $stored = $this->preferences->findForUser($userId);
        if ($stored === null) {
            return self::defaults();
        }

        try {
            return $this->normalize($stored);
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException('Stored user preferences are invalid.', 0, $exception);
        }
    }

    public function saveForUser(int|string $userId, array $input): array
    {
        $preferences = $this->normalize($input);
        $this->preferences->saveForUser($userId, $preferences);

        return $preferences;
    }

    public function setThemeForUser(int|string $userId, mixed $theme): string
    {
        $theme = $this->allowlisted($theme, self::EXPLICIT_THEMES);
        $this->preferences->setThemeForUser($userId, $theme, self::defaults());

        return $theme;
    }

    private function normalize(array $input): array
    {
        return [
            'theme' => $this->allowlisted($input['theme'] ?? null, self::THEMES),
            'timezone' => $this->timezone($input['timezone'] ?? null),
            'date_format' => $this->allowlisted($input['date_format'] ?? null, self::DATE_FORMATS),
            'time_format' => $this->allowlisted($input['time_format'] ?? null, self::TIME_FORMATS),
            'landing_page' => $this->allowlisted($input['landing_page'] ?? null, self::LANDING_PAGES),
        ];
    }

    private function allowlisted(mixed $value, array $allowed): string
    {
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            throw new InvalidArgumentException('A preference value is not allowed.');
        }

        return $value;
    }

    private function timezone(mixed $value): string
    {
        if (!is_string($value) || !in_array($value, self::timezones(), true)) {
            throw new InvalidArgumentException('The timezone is not a supported IANA identifier.');
        }

        return $value;
    }
}
