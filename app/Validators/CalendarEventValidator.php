<?php

declare(strict_types=1);

namespace App\Validators;

use App\Helpers\CalendarTimeConverter;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class CalendarEventValidator
{
    private const MAX_EVENT_DAYS = 366;
    private const MAX_VISIBLE_RANGE_DAYS = 93;

    /**
     * @return array{
     *     title: string,
     *     description: ?string,
     *     location: ?string,
     *     category: ?string,
     *     is_all_day: int,
     *     start_at_utc: ?string,
     *     end_at_utc: ?string,
     *     start_date: ?string,
     *     end_date_exclusive: ?string
     * }
     */
    public function validate(array $input, string $timezone): array
    {
        CalendarTimeConverter::timezone($timezone);

        $title = $this->requiredString($input['title'] ?? null, 'title');
        if (mb_strlen($title, 'UTF-8') > 180) {
            throw new InvalidArgumentException('The event title may not exceed 180 characters.');
        }

        $description = $this->optionalString($input['description'] ?? null, 'description');
        if ($description !== null && mb_strlen($description, 'UTF-8') > 10000) {
            throw new InvalidArgumentException('The event description may not exceed 10,000 characters.');
        }

        $location = $this->optionalString($input['location'] ?? null, 'location');
        if ($location !== null && mb_strlen($location, 'UTF-8') > 255) {
            throw new InvalidArgumentException('The event location may not exceed 255 characters.');
        }

        $category = $this->optionalString($input['category'] ?? null, 'category');
        if ($category !== null && mb_strlen($category, 'UTF-8') > 80) {
            throw new InvalidArgumentException('The event category may not exceed 80 characters.');
        }

        if (!array_key_exists('is_all_day', $input)) {
            throw new InvalidArgumentException('Choose whether the event lasts all day.');
        }
        $isAllDay = $this->booleanValue($input['is_all_day']);

        $event = [
            'title' => $title,
            'description' => $description,
            'location' => $location,
            'category' => $category,
            'is_all_day' => $isAllDay ? 1 : 0,
            'start_at_utc' => null,
            'end_at_utc' => null,
            'start_date' => null,
            'end_date_exclusive' => null,
        ];

        if ($isAllDay) {
            $startDate = $this->dateValue($input['start_date'] ?? null, 'start date');
            $endDate = $this->dateValue($input['end_date_exclusive'] ?? null, 'exclusive end date');
            $days = $this->date($startDate)->diff($this->date($endDate))->days;
            if ($endDate <= $startDate || $days === false || $days < 1 || $days > self::MAX_EVENT_DAYS) {
                throw new InvalidArgumentException('An all-day event must end after it starts and last no more than 366 days.');
            }
            $event['start_date'] = $startDate;
            $event['end_date_exclusive'] = $endDate;

            return $event;
        }

        $startLocal = $this->requiredString($input['start_at_local'] ?? null, 'start date and time');
        $endLocal = $this->requiredString($input['end_at_local'] ?? null, 'end date and time');
        try {
            $startUtc = CalendarTimeConverter::toUtc($startLocal, $timezone);
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException('Invalid event start date/time: ' . $exception->getMessage(), 0, $exception);
        }
        try {
            $endUtc = CalendarTimeConverter::toUtc($endLocal, $timezone);
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException('Invalid event end date/time: ' . $exception->getMessage(), 0, $exception);
        }

        if ($endUtc <= $startUtc) {
            throw new InvalidArgumentException('The event end must be later than its start.');
        }
        $startTimestamp = $this->utcDateTime($startUtc)->getTimestamp();
        $endTimestamp = $this->utcDateTime($endUtc)->getTimestamp();
        if ($endTimestamp - $startTimestamp > self::MAX_EVENT_DAYS * 86400) {
            throw new InvalidArgumentException('A timed event may not last more than 366 days.');
        }

        $event['start_at_utc'] = $startUtc;
        $event['end_at_utc'] = $endUtc;

        return $event;
    }

    /**
     * @return array{
     *     start_date: string,
     *     end_date_exclusive: string,
     *     window_start_utc: string,
     *     window_end_utc: string,
     *     category: ?string
     * }
     */
    public function validateRange(
        mixed $startDate,
        mixed $endDateExclusive,
        mixed $category,
        string $timezone
    ): array {
        $zone = CalendarTimeConverter::timezone($timezone);
        $start = $this->dateValue($startDate, 'range start');
        $end = $this->dateValue($endDateExclusive, 'exclusive range end');
        $days = $this->date($start)->diff($this->date($end))->days;
        if ($end <= $start || $days === false || $days < 1) {
            throw new InvalidArgumentException('The calendar date range is invalid.');
        }
        if ($days > self::MAX_VISIBLE_RANGE_DAYS) {
            throw new InvalidArgumentException('The calendar range may not exceed 93 days.');
        }

        return [
            'start_date' => $start,
            'end_date_exclusive' => $end,
            'window_start_utc' => CalendarTimeConverter::localDateBoundaryUtc($start, $zone->getName()),
            'window_end_utc' => CalendarTimeConverter::localDateBoundaryUtc($end, $zone->getName()),
            'category' => $this->categoryFilter($category),
        ];
    }

    private function booleanValue(mixed $value): bool
    {
        return match ($value) {
            true, 1, '1' => true,
            false, 0, '0' => false,
            default => throw new InvalidArgumentException('The all-day value must be true or false.'),
        };
    }

    private function requiredString(mixed $value, string $field): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('The event ' . $field . ' is required.');
        }
        if (!mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException('The event ' . $field . ' must be valid UTF-8.');
        }

        $value = trim($value);
        if ($value === '') {
            throw new InvalidArgumentException('The event ' . $field . ' is required.');
        }

        return $value;
    }

    private function optionalString(mixed $value, string $field): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw new InvalidArgumentException('The event ' . $field . ' must be text.');
        }
        if (!mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException('The event ' . $field . ' must be valid UTF-8.');
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function dateValue(mixed $value, string $field): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('The event ' . $field . ' must be a valid date.');
        }

        $this->date($value);

        return $value;
    }

    private function date(string $value): DateTimeImmutable
    {
        if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) !== 1) {
            throw new InvalidArgumentException('Use calendar dates in YYYY-MM-DD format.');
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        $errors = DateTimeImmutable::getLastErrors();
        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value
            || (int) $date->format('Y') < 1000
        ) {
            throw new InvalidArgumentException('The event date is not a valid calendar date.');
        }

        return $date;
    }

    private function utcDateTime(string $value): DateTimeImmutable
    {
        $dateTime = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
        if ($dateTime === false) {
            throw new InvalidArgumentException('The event UTC date/time is invalid.');
        }

        return $dateTime;
    }

    private function categoryFilter(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value) || ($value = trim($value)) === '' || mb_strlen($value, 'UTF-8') > 80) {
            throw new InvalidArgumentException('The category filter must contain 1 to 80 characters.');
        }

        return $value;
    }
}
