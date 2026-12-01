<?php

declare(strict_types=1);

use App\Controllers\CalendarController;
use App\Core\Request;
use App\Helpers\CalendarTimeConverter;
use App\Models\CalendarEvent;
use App\Models\UserPreferences;
use App\Services\AuthService;
use App\Services\CalendarEventService;
use App\Services\UserPreferencesService;
use App\Validators\CalendarEventValidator;

require dirname(__DIR__) . '/vendor/autoload.php';

define('BASE_PATH', dirname(__DIR__));

if (!function_exists('h')) {
    function h(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

function expectCalendar(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectCalendarInvalid(callable $callback, string $message, ?string $contains = null): void
{
    try {
        $callback();
    } catch (InvalidArgumentException $exception) {
        if ($contains !== null && !str_contains($exception->getMessage(), $contains)) {
            throw new RuntimeException($message . ' Unexpected validation message: ' . $exception->getMessage());
        }

        return;
    }

    throw new RuntimeException($message);
}

final class CalendarPreferencesModelDouble extends UserPreferences
{
    public array $timezones = [];

    public function __construct()
    {
    }

    public function findForUser(int|string $userId): ?array
    {
        return [
            'theme' => 'system',
            'timezone' => $this->timezones[$userId] ?? 'Asia/Jakarta',
            'date_format' => 'dmy',
            'time_format' => '24h',
            'landing_page' => 'dashboard',
        ];
    }
}

final class InMemoryCalendarEvent extends CalendarEvent
{
    public array $records = [];
    public array $rangeCalls = [];
    private int $nextId = 1;

    public function __construct()
    {
    }

    public function createForUser(int|string $userId, array $event): int
    {
        $id = $this->nextId++;
        $this->records[$id] = [
            'id' => $id,
            'user_id' => $userId,
            ...$event,
        ];

        return $id;
    }

    public function findForUser(int $eventId, int|string $userId): ?array
    {
        $event = $this->records[$eventId] ?? null;

        return $event !== null && $event['user_id'] === $userId ? $event : null;
    }

    public function updateForUser(int $eventId, int|string $userId, array $event): void
    {
        if ($this->findForUser($eventId, $userId) !== null) {
            $this->records[$eventId] = [...$this->records[$eventId], ...$event];
        }
    }

    public function deleteForUser(int $eventId, int|string $userId): bool
    {
        if ($this->findForUser($eventId, $userId) === null) {
            return false;
        }

        unset($this->records[$eventId]);

        return true;
    }

    public function overlappingRangeForUser(
        int|string $userId,
        string $windowStartUtc,
        string $windowEndUtc,
        string $windowStartDate,
        string $windowEndDate,
        ?string $category = null
    ): array {
        $this->rangeCalls[] = [
            'userId' => $userId,
            'windowStartUtc' => $windowStartUtc,
            'windowEndUtc' => $windowEndUtc,
            'windowStartDate' => $windowStartDate,
            'windowEndDate' => $windowEndDate,
            'category' => $category,
        ];

        return array_values(array_filter($this->records, static function (array $event) use (
            $userId,
            $windowStartUtc,
            $windowEndUtc,
            $windowStartDate,
            $windowEndDate,
            $category
        ): bool {
            if ($event['user_id'] !== $userId || ($category !== null && $event['category'] !== $category)) {
                return false;
            }

            if ($event['is_all_day'] === 1) {
                return $event['start_date'] < $windowEndDate
                    && $event['end_date_exclusive'] > $windowStartDate;
            }

            return $event['start_at_utc'] < $windowEndUtc
                && $event['end_at_utc'] > $windowStartUtc;
        }));
    }
}

$converter = CalendarTimeConverter::class;
expectCalendar(
    $converter::toUtc('2026-11-27T13:29', 'Asia/Jakarta') === '2026-11-27 06:29:00',
    'Asia/Jakarta local time did not convert to UTC.'
);
expectCalendar(
    $converter::toUtc('2026-11-27T13:29', 'UTC') === '2026-11-27 13:29:00',
    'UTC local time conversion changed the clock value.'
);
expectCalendar(
    $converter::toUtc('2026-03-08T03:30', 'America/New_York') === '2026-03-08 07:30:00',
    'A valid local time after a DST transition converted incorrectly.'
);
expectCalendar(
    $converter::fromUtc('2026-11-27 06:29:00', 'Asia/Jakarta') === '2026-11-27T13:29:00+07:00',
    'UTC timestamp did not round-trip into the saved timezone.'
);
expectCalendar(
    $converter::localDateBoundaryUtc('2026-11-27', 'Asia/Jakarta') === '2026-11-26 17:00:00',
    'A local date boundary did not use the saved timezone.'
);
expectCalendar(
    $converter::localDateBoundaryUtc('2011-12-30', 'Pacific/Apia')
        === $converter::localDateBoundaryUtc('2011-12-31', 'Pacific/Apia'),
    'A skipped local calendar date did not resolve to its transition boundary.'
);

expectCalendarInvalid(
    static fn () => $converter::toUtc('2026-03-08T02:30', 'America/New_York'),
    'A nonexistent DST local time was accepted.',
    'does not exist'
);
expectCalendarInvalid(
    static fn () => $converter::toUtc('2026-11-01T01:30', 'America/New_York'),
    'An ambiguous DST local time was accepted.',
    'ambiguous'
);
expectCalendarInvalid(
    static fn () => $converter::toUtc('2026-02-30T10:00', 'Asia/Jakarta'),
    'An impossible calendar date was accepted.'
);
expectCalendarInvalid(
    static fn () => $converter::toUtc('2026-11-27T10:00', 'Mars/Olympus'),
    'An unsupported timezone was accepted.'
);

$validator = new CalendarEventValidator();
$allDay = $validator->validate([
    'title' => '  Planning day  ',
    'description' => '',
    'location' => null,
    'category' => '  Work  ',
    'is_all_day' => '1',
    'start_date' => '2026-11-27',
    'end_date_exclusive' => '2026-11-28',
], 'Pacific/Apia');
expectCalendar(
    $allDay['start_date'] === '2026-11-27'
        && $allDay['end_date_exclusive'] === '2026-11-28'
        && $allDay['start_at_utc'] === null
        && $allDay['end_at_utc'] === null,
    'All-day dates were changed or stored as timed values.'
);
expectCalendar($allDay['title'] === 'Planning day' && $allDay['category'] === 'Work', 'Text fields were not normalized.');

$timed = $validator->validate([
    'title' => 'Call',
    'is_all_day' => false,
    'start_at_local' => '2026-11-27T13:00',
    'end_at_local' => '2026-11-27T14:00',
    'user_id' => 999,
    'timezone' => 'UTC',
], 'Asia/Jakarta');
expectCalendar(
    $timed['start_at_utc'] === '2026-11-27 06:00:00'
        && $timed['end_at_utc'] === '2026-11-27 07:00:00'
        && $timed['start_date'] === null,
    'Timed event input did not use the authoritative timezone.'
);

expectCalendarInvalid(
    static fn () => $validator->validate([
        'title' => 'Invalid',
        'is_all_day' => 0,
        'start_at_local' => '2026-11-27T14:00',
        'end_at_local' => '2026-11-27T14:00',
    ], 'Asia/Jakarta'),
    'An event with an end equal to its start was accepted.',
    'later'
);
expectCalendarInvalid(
    static fn () => $validator->validate([
        'title' => 'Invalid',
        'is_all_day' => 1,
        'start_date' => '2026-11-28',
        'end_date_exclusive' => '2026-11-28',
    ], 'Asia/Jakarta'),
    'An all-day event with an empty range was accepted.'
);
expectCalendarInvalid(
    static fn () => $validator->validate([
        'title' => 'Invalid',
        'is_all_day' => 1,
        'start_date' => '2026-11-29',
        'end_date_exclusive' => '2026-11-28',
    ], 'Asia/Jakarta'),
    'An all-day event with a reversed range was accepted.'
);
expectCalendarInvalid(
    static fn () => $validator->validate([
        'title' => 'Invalid',
        'is_all_day' => 'yes',
        'start_at_local' => '2026-11-27T13:00',
        'end_at_local' => '2026-11-27T14:00',
    ], 'Asia/Jakarta'),
    'An invalid all-day boolean representation was accepted.'
);
expectCalendarInvalid(
    static fn () => $validator->validateRange('2026-11-01', '2027-03-01', null, 'Asia/Jakarta'),
    'A visible range longer than 93 days was accepted.',
    '93 days'
);
expectCalendarInvalid(
    static fn () => $validator->validateRange('2026-11-27', '2026-11-28', [], 'Asia/Jakarta'),
    'A non-string category filter was accepted.'
);
expectCalendarInvalid(
    static fn () => $validator->validate([
        'title' => 'Invalid',
        'category' => str_repeat('x', 81),
        'is_all_day' => true,
        'start_date' => '2026-11-27',
        'end_date_exclusive' => '2026-11-28',
    ], 'Asia/Jakarta'),
    'An overlong category was accepted.'
);

$preferencesModel = new CalendarPreferencesModelDouble();
$preferences = new UserPreferencesService($preferencesModel);
$eventModel = new InMemoryCalendarEvent();
$service = new CalendarEventService($eventModel, $validator, $preferences);
$ownerEventId = $service->createForUser(7, [
    'title' => 'Timed event',
    'is_all_day' => '0',
    'start_at_local' => '2026-11-27T13:00',
    'end_at_local' => '2026-11-27T14:00',
    'category' => 'Work',
    'user_id' => 99,
    'timezone' => 'UTC',
]);
expectCalendar($eventModel->records[$ownerEventId]['user_id'] === 7, 'A submitted user_id overrode the authenticated owner.');
expectCalendar(
    $eventModel->records[$ownerEventId]['start_at_utc'] === '2026-11-27 06:00:00',
    'The timed event was not persisted as UTC.'
);
expectCalendar($service->findForUser($ownerEventId, 8) === null, 'A foreign owner could read an event.');
expectCalendar($service->updateForUser($ownerEventId, 8, ['title' => 'Changed']) === null, 'A foreign owner could update an event.');
expectCalendar(!$service->deleteForUser($ownerEventId, 8), 'A foreign owner could delete an event.');

$preferencesModel->timezones[7] = 'Europe/Paris';
$changedTimezoneEvent = $service->findForUser($ownerEventId, 7);
expectCalendar(
    $changedTimezoneEvent !== null
        && $changedTimezoneEvent['start'] === '2026-11-27T07:00:00+01:00'
        && $eventModel->records[$ownerEventId]['start_at_utc'] === '2026-11-27 06:00:00',
    'Changing the saved timezone changed the stored event instant.'
);

$allDayEventId = $service->createForUser(7, [
    'title' => 'All-day event',
    'is_all_day' => true,
    'start_date' => '2026-11-28',
    'end_date_exclusive' => '2026-11-29',
    'category' => 'Personal',
]);
$rangeEvents = $service->eventsForUserRange(7, '2026-11-27', '2026-11-29', 'Work');
expectCalendar(
    count($rangeEvents) === 1 && $rangeEvents[0]['id'] === (string) $ownerEventId,
    'The category filter did not scope event results.'
);
expectCalendar(
    $eventModel->rangeCalls[0]['windowStartUtc'] === '2026-11-26 23:00:00'
        && $eventModel->rangeCalls[0]['windowEndUtc'] === '2026-11-28 23:00:00',
    'The visible time range did not use the saved Europe/Paris timezone.'
);
$allRangeEvents = $service->eventsForUserRange(7, '2026-11-27', '2026-11-29');
expectCalendar(
    count($allRangeEvents) === 2
        && $allRangeEvents[0]['id'] === (string) $ownerEventId
        && $allRangeEvents[1]['id'] === (string) $allDayEventId,
    'Timed and all-day event results were not merged in a stable order.'
);
expectCalendar(
    $allRangeEvents[1]['start'] === '2026-11-28'
        && $allRangeEvents[1]['end'] === '2026-11-29'
        && $allRangeEvents[1]['allDay'] === true,
    'All-day event API output changed date-only values.'
);
$eventModel->records[90] = [
    'id' => 90,
    'user_id' => 7,
    'title' => 'Timed overlap',
    'description' => null,
    'location' => null,
    'category' => 'Work',
    'is_all_day' => 0,
    'start_at_utc' => '2026-11-26 22:00:00',
    'end_at_utc' => '2026-11-27 00:30:00',
    'start_date' => null,
    'end_date_exclusive' => null,
    'created_at_utc' => '2026-11-26 22:00:00',
    'updated_at_utc' => '2026-11-26 22:00:00',
];
$eventModel->records[91] = [
    'id' => 91,
    'user_id' => 7,
    'title' => 'All-day overlap',
    'description' => null,
    'location' => null,
    'category' => 'Work',
    'is_all_day' => 1,
    'start_at_utc' => null,
    'end_at_utc' => null,
    'start_date' => '2026-11-26',
    'end_date_exclusive' => '2026-11-28',
    'created_at_utc' => '2026-11-26 22:00:00',
    'updated_at_utc' => '2026-11-26 22:00:00',
];
$overlappingEvents = $service->eventsForUserRange(7, '2026-11-27', '2026-11-28');
expectCalendar(
    in_array('90', array_column($overlappingEvents, 'id'), true)
        && in_array('91', array_column($overlappingEvents, 'id'), true),
    'The service omitted events that begin before but overlap the visible range.'
);

$makeSortRecord = static function (
    int $id,
    int $isAllDay,
    ?string $startAtUtc,
    ?string $endAtUtc,
    ?string $startDate,
    ?string $endDateExclusive
): array {
    return [
        'id' => $id,
        'user_id' => 7,
        'title' => 'Sort event ' . $id,
        'description' => null,
        'location' => null,
        'category' => 'Sort',
        'is_all_day' => $isAllDay,
        'start_at_utc' => $startAtUtc,
        'end_at_utc' => $endAtUtc,
        'start_date' => $startDate,
        'end_date_exclusive' => $endDateExclusive,
        'created_at_utc' => '2026-11-27 00:00:00',
        'updated_at_utc' => '2026-11-27 00:00:00',
    ];
};

$preferencesModel->timezones[7] = 'Pacific/Apia';
$eventModel->records[803] = $makeSortRecord(803, 1, null, null, '2011-12-29', '2011-12-30');
$eventModel->records[802] = $makeSortRecord(802, 1, null, null, '2011-12-30', '2011-12-31');
$eventModel->records[801] = $makeSortRecord(801, 1, null, null, '2011-12-31', '2012-01-01');
$skippedDateEvents = $service->eventsForUserRange(7, '2011-12-29', '2012-01-01', 'Sort');
expectCalendar(
    array_column($skippedDateEvents, 'start') === ['2011-12-29', '2011-12-30', '2011-12-31']
        && array_column($skippedDateEvents, 'id') === ['803', '802', '801'],
    'All-day events did not retain distinct civil-date order around Apia\'s skipped date.'
);

$preferencesModel->timezones[7] = 'Asia/Jakarta';
$eventModel->records[905] = $makeSortRecord(
    905,
    0,
    '2026-11-27 00:00:00',
    '2026-11-27 01:00:00',
    null,
    null
);
$eventModel->records[902] = $makeSortRecord(902, 1, null, null, '2026-11-27', '2026-11-28');
$eventModel->records[904] = $makeSortRecord(
    904,
    0,
    '2026-11-26 17:30:00',
    '2026-11-26 18:30:00',
    null,
    null
);
$eventModel->records[903] = $makeSortRecord(
    903,
    0,
    '2026-11-27 00:00:00',
    '2026-11-27 01:00:00',
    null,
    null
);
$eventModel->records[901] = $makeSortRecord(901, 1, null, null, '2026-11-27', '2026-11-28');
$sameDateEvents = $service->eventsForUserRange(7, '2026-11-27', '2026-11-28', 'Sort');
expectCalendar(
    array_column($sameDateEvents, 'id') === ['901', '902', '904', '903', '905']
        && array_column($sameDateEvents, 'start') === [
            '2026-11-27',
            '2026-11-27',
            '2026-11-27T00:30:00+07:00',
            '2026-11-27T07:00:00+07:00',
            '2026-11-27T07:00:00+07:00',
        ],
    'Mixed events were not ordered by local date, all-day priority, local time, and ID.'
);

$auth = new class extends AuthService {
    public function __construct()
    {
    }

    public function user(): ?array
    {
        return ['id' => 7, 'name' => 'Calendar User', 'role' => 'regular_user'];
    }
};
$controller = new CalendarController($auth, $service, $preferences);
$recordCountBeforeController = count($eventModel->records);

$_SESSION = ['csrf_token' => 'expected-token'];
$_POST = [
    '_token' => 'wrong-token',
    'title' => 'Must not be created',
    'is_all_day' => '0',
    'start_at_local' => '2026-11-27T13:00',
    'end_at_local' => '2026-11-27T14:00',
];
$invalidCsrf = $controller->store(new Request('POST', '/calendar/events'));
expectCalendar($invalidCsrf->statusCode() === 419, 'Invalid CSRF was accepted for event creation.');
expectCalendar(
    count($eventModel->records) === $recordCountBeforeController,
    'An event was created despite invalid CSRF.'
);
$_POST['_token'] = 'wrong-token';
$invalidCsrfUpdate = $controller->update(
    new Request('POST', '/calendar/events/' . $ownerEventId, ['event' => (string) $ownerEventId])
);
$invalidCsrfDelete = $controller->delete(
    new Request('POST', '/calendar/events/' . $ownerEventId . '/delete', ['event' => (string) $ownerEventId])
);
expectCalendar(
    $invalidCsrfUpdate->statusCode() === 419
        && $invalidCsrfDelete->statusCode() === 419
        && $eventModel->records[$ownerEventId]['title'] === 'Timed event',
    'Invalid CSRF reached event update or deletion.'
);

$_SESSION = ['csrf_token' => 'expected-token'];
$_POST['_token'] = 'expected-token';
$createdResponse = $controller->store(new Request('POST', '/calendar/events'));
expectCalendar(
    $createdResponse->statusCode() === 302
        && $createdResponse->header('Location') === '/calendar'
        && count($eventModel->records) === $recordCountBeforeController + 1,
    'A valid controller create did not use the existing redirect convention.'
);
$controllerCreated = array_filter(
    $eventModel->records,
    static fn (array $event): bool => $event['title'] === 'Must not be created'
);
expectCalendar(
    count($controllerCreated) === 1 && array_values($controllerCreated)[0]['user_id'] === 7,
    'The controller trusted submitted owner data.'
);

$_GET = ['start' => '2026-11-27', 'end' => '2026-11-29'];
$jsonResponse = $controller->events(new Request('GET', '/calendar/events'));
expectCalendar($jsonResponse->statusCode() === 200, 'Calendar events endpoint did not return HTTP 200.');
expectCalendar(
    str_contains((string) $jsonResponse->header('Content-Type'), 'application/json')
        && is_array(json_decode($jsonResponse->content(), true)),
    'Calendar events endpoint did not return JSON.'
);

$_GET = ['start' => '2026-11-27', 'end' => '2027-03-01'];
$invalidRangeResponse = $controller->events(new Request('GET', '/calendar/events'));
expectCalendar($invalidRangeResponse->statusCode() === 422, 'Invalid calendar range did not return HTTP 422.');

$_GET = [];
$_SESSION = [];
$indexResponse = $controller->index(new Request('GET', '/calendar'));
expectCalendar($indexResponse->statusCode() === 200, 'Calendar controller index did not return HTTP 200.');

$foreignId = $service->createForUser(8, [
    'title' => 'Private to another user',
    'is_all_day' => true,
    'start_date' => '2026-11-27',
    'end_date_exclusive' => '2026-11-28',
]);
$foreignEdit = $controller->edit(new Request('GET', '/calendar/events/' . $foreignId . '/edit', ['event' => (string) $foreignId]));
expectCalendar($foreignEdit->statusCode() === 404, 'The edit endpoint distinguished or exposed a foreign-owned event.');
$_SESSION = ['csrf_token' => 'expected-token'];
$_POST = [
    '_token' => 'expected-token',
    'title' => 'Attempted cross-owner change',
    'is_all_day' => '1',
    'start_date' => '2026-11-27',
    'end_date_exclusive' => '2026-11-28',
];
$foreignUpdate = $controller->update(
    new Request('POST', '/calendar/events/' . $foreignId, ['event' => (string) $foreignId])
);
$foreignDelete = $controller->delete(
    new Request('POST', '/calendar/events/' . $foreignId . '/delete', ['event' => (string) $foreignId])
);
expectCalendar(
    $foreignUpdate->statusCode() === 404
        && $foreignDelete->statusCode() === 404
        && $eventModel->records[$foreignId]['title'] === 'Private to another user',
    'A foreign owner could update or delete an event through the controller.'
);

$migration = require dirname(__DIR__) . '/database/migrations/20261127_002_create_calendar_events.php';
$schema = $migration['schema']['calendar_events'];
expectCalendar($migration['name'] === '20261127_002_create_calendar_events', 'Calendar migration name did not follow project ordering.');
expectCalendar(
    $schema['foreign_keys']['calendar_events_user_fk']['on_delete'] === 'CASCADE'
        && isset($schema['indexes']['calendar_events_user_timed_start_index'])
        && isset($schema['indexes']['calendar_events_user_all_day_start_index'])
        && $schema['checks'] === ['calendar_events_valid_range'],
    'Calendar migration schema metadata is missing required ownership or range contracts.'
);

fwrite(STDOUT, "Calendar event foundation tests passed without a database connection.\n");
