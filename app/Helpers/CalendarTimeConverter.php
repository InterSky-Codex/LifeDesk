<?php

declare(strict_types=1);

namespace App\Helpers;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use UnexpectedValueException;

final class CalendarTimeConverter
{
    private const TRANSITION_WINDOW_SECONDS = 172800;

    public static function timezone(string $timezone): DateTimeZone
    {
        if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw new InvalidArgumentException('The timezone is not a supported IANA identifier.');
        }

        return new DateTimeZone($timezone);
    }

    public static function toUtc(string $localDateTime, string $timezone): string
    {
        $zone = self::timezone($timezone);
        $wallTimestamp = self::parseLocalDateTime($localDateTime)->getTimestamp();
        $candidates = self::candidateTimestamps($localDateTime, $wallTimestamp, $zone);

        if ($candidates === []) {
            throw new InvalidArgumentException('This local time does not exist in the selected timezone.');
        }
        if (count($candidates) !== 1) {
            throw new InvalidArgumentException('This local time is ambiguous in the selected timezone.');
        }

        return self::utcString($candidates[0]);
    }

    public static function fromUtc(string $utcDateTime, string $timezone): string
    {
        $zone = self::timezone($timezone);
        if (preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $utcDateTime) !== 1) {
            throw new UnexpectedValueException('Stored UTC date/time is invalid.');
        }

        $utc = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $utcDateTime,
            new DateTimeZone('UTC')
        );
        $errors = DateTimeImmutable::getLastErrors();
        if (
            $utc === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $utc->format('Y-m-d H:i:s') !== $utcDateTime
            || (int) $utc->format('Y') < 1000
        ) {
            throw new UnexpectedValueException('Stored UTC date/time is invalid.');
        }

        return $utc->setTimezone($zone)->format('Y-m-d\TH:i:sP');
    }

    public static function localDateBoundaryUtc(string $date, string $timezone): string
    {
        $zone = self::timezone($timezone);
        $wallTimestamp = self::parseDate($date)->getTimestamp();
        $localMidnight = $date . 'T00:00';
        $candidates = self::candidateTimestamps($localMidnight, $wallTimestamp, $zone);

        if ($candidates !== []) {
            return self::utcString(min($candidates));
        }

        $transitions = $zone->getTransitions(
            $wallTimestamp - self::TRANSITION_WINDOW_SECONDS,
            $wallTimestamp + self::TRANSITION_WINDOW_SECONDS
        );
        if (is_array($transitions)) {
            $previousOffset = (int) $transitions[0]['offset'];
            foreach (array_slice($transitions, 1) as $transition) {
                $transitionTimestamp = (int) $transition['ts'];
                $nextOffset = (int) $transition['offset'];
                $beforeLocal = $transitionTimestamp + $previousOffset;
                $afterLocal = $transitionTimestamp + $nextOffset;

                if ($beforeLocal <= $wallTimestamp && $afterLocal > $wallTimestamp) {
                    return self::utcString($transitionTimestamp);
                }

                $previousOffset = $nextOffset;
            }
        }

        throw new InvalidArgumentException('This calendar date cannot be represented in the selected timezone.');
    }

    private static function parseLocalDateTime(string $value): DateTimeImmutable
    {
        if (preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}\z/', $value) !== 1) {
            throw new InvalidArgumentException('Use a local date and time in YYYY-MM-DDTHH:MM format.');
        }

        $wall = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i',
            str_replace('T', ' ', $value),
            new DateTimeZone('UTC')
        );
        $errors = DateTimeImmutable::getLastErrors();
        if (
            $wall === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $wall->format('Y-m-d\TH:i') !== $value
            || (int) $wall->format('Y') < 1000
        ) {
            throw new InvalidArgumentException('The local date and time is invalid.');
        }

        return $wall;
    }

    private static function parseDate(string $value): DateTimeImmutable
    {
        if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) !== 1) {
            throw new InvalidArgumentException('Use a date in YYYY-MM-DD format.');
        }

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $value,
            new DateTimeZone('UTC')
        );
        $errors = DateTimeImmutable::getLastErrors();
        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value
            || (int) $date->format('Y') < 1000
        ) {
            throw new InvalidArgumentException('The calendar date is invalid.');
        }

        return $date;
    }

    /** @return list<int> */
    private static function candidateTimestamps(
        string $localDateTime,
        int $wallTimestamp,
        DateTimeZone $timezone
    ): array {
        $transitions = $timezone->getTransitions(
            $wallTimestamp - self::TRANSITION_WINDOW_SECONDS,
            $wallTimestamp + self::TRANSITION_WINDOW_SECONDS
        );
        $offsets = is_array($transitions)
            ? array_unique(array_map(
                static fn (array $transition): int => (int) $transition['offset'],
                $transitions
            ))
            : [$timezone->getOffset(new DateTimeImmutable('@' . $wallTimestamp))];

        $candidates = [];
        foreach ($offsets as $offset) {
            $timestamp = $wallTimestamp - $offset;
            $local = (new DateTimeImmutable('@' . $timestamp))
                ->setTimezone($timezone)
                ->format('Y-m-d\TH:i');
            if ($local === $localDateTime) {
                $candidates[] = $timestamp;
            }
        }

        return array_values(array_unique($candidates));
    }

    private static function utcString(int $timestamp): string
    {
        $utc = new DateTimeImmutable('@' . $timestamp);
        if ((int) $utc->format('Y') < 1000 || (int) $utc->format('Y') > 9999) {
            throw new InvalidArgumentException('The date is outside the supported database range.');
        }

        return $utc->format('Y-m-d H:i:s');
    }
}
