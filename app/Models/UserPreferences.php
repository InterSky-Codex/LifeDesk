<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\UnsignedBigIntId;
use InvalidArgumentException;
use PDO;
use UnexpectedValueException;

class UserPreferences
{
    private const FIELDS = ['theme', 'timezone', 'date_format', 'time_format', 'landing_page'];

    public function __construct(private readonly PDO $database)
    {
    }

    public function findForUser(int|string $userId): ?array
    {
        $userId = $this->assertUserId($userId);
        $statement = $this->database->prepare(
            'SELECT theme, timezone, date_format, time_format, landing_page
             FROM user_preferences WHERE user_id = :user_id'
        );
        $statement->execute(['user_id' => $userId]);
        $preferences = $statement->fetch();

        if ($preferences === false) {
            return null;
        }
        if (!is_array($preferences)) {
            throw new UnexpectedValueException('User preferences query returned an invalid result.');
        }

        $result = [];
        foreach (self::FIELDS as $field) {
            if (!isset($preferences[$field]) || !is_string($preferences[$field])) {
                throw new UnexpectedValueException('Stored user preferences have an invalid shape.');
            }
            $result[$field] = $preferences[$field];
        }

        return $result;
    }

    public function saveForUser(int|string $userId, array $preferences): void
    {
        $userId = $this->assertUserId($userId);
        $values = $this->values($preferences);
        $statement = $this->database->prepare(
            'INSERT INTO user_preferences (user_id, theme, timezone, date_format, time_format, landing_page)
             VALUES (:user_id, :theme, :timezone, :date_format, :time_format, :landing_page)
             ON DUPLICATE KEY UPDATE
                theme = :update_theme,
                timezone = :update_timezone,
                date_format = :update_date_format,
                time_format = :update_time_format,
                landing_page = :update_landing_page'
        );
        $statement->execute([
            'user_id' => $userId,
            ...$values,
            'update_theme' => $values['theme'],
            'update_timezone' => $values['timezone'],
            'update_date_format' => $values['date_format'],
            'update_time_format' => $values['time_format'],
            'update_landing_page' => $values['landing_page'],
        ]);
    }

    public function setThemeForUser(int|string $userId, string $theme, array $defaults): void
    {
        $userId = $this->assertUserId($userId);
        $values = $this->values($defaults);
        $statement = $this->database->prepare(
            'INSERT INTO user_preferences (user_id, theme, timezone, date_format, time_format, landing_page)
             VALUES (:user_id, :theme, :timezone, :date_format, :time_format, :landing_page)
             ON DUPLICATE KEY UPDATE theme = :update_theme'
        );
        $statement->execute([
            'user_id' => $userId,
            ...$values,
            'theme' => $theme,
            'update_theme' => $theme,
        ]);
    }

    private function values(array $preferences): array
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            if (!isset($preferences[$field]) || !is_string($preferences[$field])) {
                throw new InvalidArgumentException('User preferences must contain string values for every field.');
            }
            $values[$field] = $preferences[$field];
        }

        return $values;
    }

    private function assertUserId(int|string $userId): int|string
    {
        $normalized = UnsignedBigIntId::normalize($userId);
        if ($normalized === null) {
            throw new InvalidArgumentException('Authenticated user ID is invalid.');
        }

        return UnsignedBigIntId::toPhpValue($normalized);
    }
}
