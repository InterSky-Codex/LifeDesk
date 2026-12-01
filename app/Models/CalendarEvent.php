<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\UnsignedBigIntId;
use InvalidArgumentException;
use PDO;

class CalendarEvent
{
    private const SELECT_COLUMNS = 'id, user_id, title, description, location, category, is_all_day,
        start_at_utc, end_at_utc, start_date, end_date_exclusive, created_at_utc, updated_at_utc';

    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * @param array{
     *     title: string,
     *     description: ?string,
     *     location: ?string,
     *     category: ?string,
     *     is_all_day: int,
     *     start_at_utc: ?string,
     *     end_at_utc: ?string,
     *     start_date: ?string,
     *     end_date_exclusive: ?string,
     *     created_at_utc: string,
     *     updated_at_utc: string
     * } $event
     */
    public function createForUser(int|string $userId, array $event): int
    {
        $userId = $this->assertUserId($userId);
        $statement = $this->database->prepare(
            'INSERT INTO calendar_events (
                user_id, title, description, location, category, is_all_day,
                start_at_utc, end_at_utc, start_date, end_date_exclusive,
                created_at_utc, updated_at_utc
             ) VALUES (
                :user_id, :title, :description, :location, :category, :is_all_day,
                :start_at_utc, :end_at_utc, :start_date, :end_date_exclusive,
                :created_at_utc, :updated_at_utc
             )'
        );
        $statement->execute([
            'user_id' => $userId,
            'title' => $event['title'],
            'description' => $event['description'],
            'location' => $event['location'],
            'category' => $event['category'],
            'is_all_day' => $event['is_all_day'],
            'start_at_utc' => $event['start_at_utc'],
            'end_at_utc' => $event['end_at_utc'],
            'start_date' => $event['start_date'],
            'end_date_exclusive' => $event['end_date_exclusive'],
            'created_at_utc' => $event['created_at_utc'],
            'updated_at_utc' => $event['updated_at_utc'],
        ]);

        return (int) $this->database->lastInsertId();
    }

    public function findForUser(int $eventId, int|string $userId): ?array
    {
        $userId = $this->assertIds($eventId, $userId);
        $statement = $this->database->prepare(
            'SELECT ' . self::SELECT_COLUMNS . '
             FROM calendar_events
             WHERE id = :id AND user_id = :user_id
             LIMIT 1'
        );
        $statement->execute(['id' => $eventId, 'user_id' => $userId]);
        $event = $statement->fetch();

        return is_array($event) ? $event : null;
    }

    /**
     * @param array{
     *     title: string,
     *     description: ?string,
     *     location: ?string,
     *     category: ?string,
     *     is_all_day: int,
     *     start_at_utc: ?string,
     *     end_at_utc: ?string,
     *     start_date: ?string,
     *     end_date_exclusive: ?string,
     *     updated_at_utc: string
     * } $event
     */
    public function updateForUser(int $eventId, int|string $userId, array $event): void
    {
        $userId = $this->assertIds($eventId, $userId);
        $statement = $this->database->prepare(
            'UPDATE calendar_events
             SET title = :title, description = :description, location = :location,
                 category = :category, is_all_day = :is_all_day,
                 start_at_utc = :start_at_utc, end_at_utc = :end_at_utc,
                 start_date = :start_date, end_date_exclusive = :end_date_exclusive,
                 updated_at_utc = :updated_at_utc
             WHERE id = :id AND user_id = :user_id'
        );
        $statement->execute([
            'id' => $eventId,
            'user_id' => $userId,
            'title' => $event['title'],
            'description' => $event['description'],
            'location' => $event['location'],
            'category' => $event['category'],
            'is_all_day' => $event['is_all_day'],
            'start_at_utc' => $event['start_at_utc'],
            'end_at_utc' => $event['end_at_utc'],
            'start_date' => $event['start_date'],
            'end_date_exclusive' => $event['end_date_exclusive'],
            'updated_at_utc' => $event['updated_at_utc'],
        ]);
    }

    public function deleteForUser(int $eventId, int|string $userId): bool
    {
        $userId = $this->assertIds($eventId, $userId);
        $statement = $this->database->prepare(
            'DELETE FROM calendar_events WHERE id = :id AND user_id = :user_id'
        );
        $statement->execute(['id' => $eventId, 'user_id' => $userId]);

        return $statement->rowCount() === 1;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function overlappingRangeForUser(
        int|string $userId,
        string $windowStartUtc,
        string $windowEndUtc,
        string $windowStartDate,
        string $windowEndDate,
        ?string $category = null
    ): array {
        $userId = $this->assertUserId($userId);
        $categoryCondition = $category === null ? '' : ' AND category = :category';

        $timed = $this->database->prepare(
            'SELECT ' . self::SELECT_COLUMNS . '
             FROM calendar_events
             WHERE user_id = :user_id AND is_all_day = 0
               AND start_at_utc < :window_end_utc
               AND end_at_utc > :window_start_utc'
             . $categoryCondition
        );
        $timedParameters = [
            'user_id' => $userId,
            'window_start_utc' => $windowStartUtc,
            'window_end_utc' => $windowEndUtc,
        ];
        if ($category !== null) {
            $timedParameters['category'] = $category;
        }
        $timed->execute($timedParameters);

        $allDay = $this->database->prepare(
            'SELECT ' . self::SELECT_COLUMNS . '
             FROM calendar_events
             WHERE user_id = :user_id AND is_all_day = 1
               AND start_date < :window_end_date
               AND end_date_exclusive > :window_start_date'
             . $categoryCondition
        );
        $allDayParameters = [
            'user_id' => $userId,
            'window_start_date' => $windowStartDate,
            'window_end_date' => $windowEndDate,
        ];
        if ($category !== null) {
            $allDayParameters['category'] = $category;
        }
        $allDay->execute($allDayParameters);

        return array_merge($timed->fetchAll(), $allDay->fetchAll());
    }

    private function assertIds(int $eventId, int|string $userId): int|string
    {
        if ($eventId < 1) {
            throw new InvalidArgumentException('Calendar event ID is invalid.');
        }

        return $this->assertUserId($userId);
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
