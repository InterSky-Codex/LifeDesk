<?php

declare(strict_types=1);

namespace App\Helpers;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

final class PreferenceDateTimeFormatter
{
    private const TIMESTAMP_TIMEZONE = 'Asia/Jakarta';

    public static function formatDate(mixed $value, mixed $dateFormat): ?string
    {
        $pattern = self::datePattern($dateFormat);
        if (!is_string($value) || $pattern === null) {
            return null;
        }

        $date = self::parse($value, 'Y-m-d', new DateTimeZone('UTC'));
        return $date?->format($pattern);
    }

    /**
     * @return array{display: string, datetime: string}|null
     */
    public static function formatTimestamp(
        mixed $value,
        mixed $dateFormat,
        mixed $timeFormat
    ): ?array {
        $datePattern = self::datePattern($dateFormat);
        $timePattern = match ($timeFormat) {
            '12h' => 'g:i A',
            '24h' => 'H:i',
            default => null,
        };
        if (!is_string($value) || $datePattern === null || $timePattern === null) {
            return null;
        }

        $dateTime = self::parse(
            $value,
            'Y-m-d H:i:s',
            new DateTimeZone(self::TIMESTAMP_TIMEZONE)
        );
        if ($dateTime === null) {
            return null;
        }

        return [
            'display' => $dateTime->format($datePattern . ' ' . $timePattern),
            'datetime' => $dateTime->format(DateTimeInterface::ATOM),
        ];
    }

    private static function datePattern(mixed $dateFormat): ?string
    {
        return match ($dateFormat) {
            'dmy' => 'd/m/Y',
            'mdy' => 'm/d/Y',
            'iso' => 'Y-m-d',
            default => null,
        };
    }

    private static function parse(
        string $value,
        string $pattern,
        DateTimeZone $timezone
    ): ?DateTimeImmutable {
        $dateTime = DateTimeImmutable::createFromFormat('!' . $pattern, $value, $timezone);
        $errors = DateTimeImmutable::getLastErrors();

        if (
            $dateTime === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $dateTime->format($pattern) !== $value
        ) {
            return null;
        }

        return $dateTime;
    }
}
