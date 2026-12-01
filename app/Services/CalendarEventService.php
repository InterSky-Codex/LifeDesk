<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\UnsignedBigIntId;
use App\Helpers\CalendarTimeConverter;
use App\Models\CalendarEvent;
use App\Validators\CalendarEventValidator;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use UnexpectedValueException;

final class CalendarEventService
{
    public function __construct(
        private readonly CalendarEvent $events,
        private readonly CalendarEventValidator $validator,
        private readonly UserPreferencesService $preferences
    ) {
    }

    public function createForUser(int|string $userId, array $input): int
    {
        $userId = $this->ownerId($userId);
        $timezone = $this->timezoneForUser($userId);
        $event = $this->validator->validate($input, $timezone->getName());
        $now = $this->nowUtc();

        return $this->events->createForUser($userId, [
            ...$event,
            'created_at_utc' => $now,
            'updated_at_utc' => $now,
        ]);
    }

    public function findForUser(int $eventId, int|string $userId): ?array
    {
        $userId = $this->ownerId($userId);
        $event = $this->events->findForUser($eventId, $userId);
        if ($event === null) {
            return null;
        }

        return $this->toApiEvent($event, $this->timezoneForUser($userId));
    }

    public function updateForUser(int $eventId, int|string $userId, array $input): ?array
    {
        $userId = $this->ownerId($userId);
        $existing = $this->events->findForUser($eventId, $userId);
        if ($existing === null) {
            return null;
        }

        $timezone = $this->timezoneForUser($userId);
        $event = $this->validator->validate($input, $timezone->getName());
        $this->events->updateForUser($eventId, $userId, [
            ...$event,
            'updated_at_utc' => $this->nowUtc(),
        ]);
        $updated = $this->events->findForUser($eventId, $userId);

        return $updated === null ? null : $this->toApiEvent($updated, $timezone);
    }

    public function deleteForUser(int $eventId, int|string $userId): bool
    {
        return $this->events->deleteForUser($eventId, $this->ownerId($userId));
    }

    /**
     * @return list<array{
     *     id: string,
     *     title: string,
     *     start: string,
     *     end: string,
     *     allDay: bool,
     *     extendedProps: array{description: ?string, location: ?string, category: ?string}
     * }>
     */
    public function eventsForUserRange(
        int|string $userId,
        mixed $startDate,
        mixed $endDateExclusive,
        mixed $category = null
    ): array {
        $userId = $this->ownerId($userId);
        $timezone = $this->timezoneForUser($userId);
        $range = $this->validator->validateRange(
            $startDate,
            $endDateExclusive,
            $category,
            $timezone->getName()
        );
        $records = $this->events->overlappingRangeForUser(
            $userId,
            $range['window_start_utc'],
            $range['window_end_utc'],
            $range['start_date'],
            $range['end_date_exclusive'],
            $range['category']
        );

        $sortableEvents = [];
        foreach ($records as $record) {
            $isAllDay = (int) ($record['is_all_day'] ?? 0) === 1;
            $event = $this->toApiEvent($record, $timezone);
            if ($isAllDay) {
                $sortDate = (string) $record['start_date'];
                $sortTime = '';
            } else {
                $localStart = (string) $event['start'];
                $sortDate = substr($localStart, 0, 10);
                $sortTime = substr($localStart, 11, 8);
            }
            $sortableEvents[] = [
                'sort_date' => $sortDate,
                'sort_time' => $sortTime,
                'is_all_day' => $isAllDay,
                'id' => (int) $record['id'],
                'event' => $event,
            ];
        }
        usort($sortableEvents, static function (array $left, array $right): int {
            $dateComparison = strcmp($left['sort_date'], $right['sort_date']);
            if ($dateComparison !== 0) {
                return $dateComparison;
            }
            if ($left['is_all_day'] !== $right['is_all_day']) {
                return $left['is_all_day'] ? -1 : 1;
            }
            if (!$left['is_all_day']) {
                $timeComparison = strcmp($left['sort_time'], $right['sort_time']);
                if ($timeComparison !== 0) {
                    return $timeComparison;
                }
            }

            return $left['id'] <=> $right['id'];
        });

        return array_values(array_column($sortableEvents, 'event'));
    }

    private function toApiEvent(array $event, DateTimeZone $timezone): array
    {
        $isAllDay = (int) $event['is_all_day'] === 1;

        return [
            'id' => (string) $event['id'],
            'title' => (string) $event['title'],
            'start' => $isAllDay
                ? (string) $event['start_date']
                : CalendarTimeConverter::fromUtc((string) $event['start_at_utc'], $timezone->getName()),
            'end' => $isAllDay
                ? (string) $event['end_date_exclusive']
                : CalendarTimeConverter::fromUtc((string) $event['end_at_utc'], $timezone->getName()),
            'allDay' => $isAllDay,
            'extendedProps' => [
                'description' => $event['description'],
                'location' => $event['location'],
                'category' => $event['category'],
            ],
        ];
    }

    private function timezoneForUser(int|string $userId): DateTimeZone
    {
        $userId = $this->ownerId($userId);
        $preferences = $this->preferences->forUser($userId);
        $timezone = $preferences['timezone'] ?? null;
        if (!is_string($timezone)) {
            throw new UnexpectedValueException('Stored user timezone is invalid.');
        }

        try {
            return CalendarTimeConverter::timezone($timezone);
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedValueException('Stored user timezone is invalid.', 0, $exception);
        }
    }

    private function ownerId(int|string $userId): int|string
    {
        $normalized = UnsignedBigIntId::normalize($userId);
        if ($normalized === null) {
            throw new InvalidArgumentException('Authenticated user ID is invalid.');
        }

        return UnsignedBigIntId::toPhpValue($normalized);
    }

    private function nowUtc(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }
}
