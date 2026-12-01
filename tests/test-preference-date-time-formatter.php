<?php

declare(strict_types=1);

use App\Helpers\PreferenceDateTimeFormatter;

require dirname(__DIR__) . '/vendor/autoload.php';

function expectPreferenceDateTime(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

expectPreferenceDateTime(
    PreferenceDateTimeFormatter::formatDate('2026-03-05', 'dmy') === '05/03/2026',
    'DD/MM/YYYY formatting failed.'
);
expectPreferenceDateTime(
    PreferenceDateTimeFormatter::formatDate('2026-03-05', 'mdy') === '03/05/2026',
    'MM/DD/YYYY formatting failed.'
);
expectPreferenceDateTime(
    PreferenceDateTimeFormatter::formatDate('2026-03-05', 'iso') === '2026-03-05',
    'ISO date formatting failed.'
);
expectPreferenceDateTime(
    PreferenceDateTimeFormatter::formatDate(null, 'dmy') === null,
    'A null date was not handled safely.'
);
expectPreferenceDateTime(
    PreferenceDateTimeFormatter::formatDate('2026-02-30', 'iso') === null,
    'An impossible calendar date was accepted.'
);
expectPreferenceDateTime(
    PreferenceDateTimeFormatter::formatDate('0000-00-00', 'iso') === null,
    'A zero date was accepted.'
);
expectPreferenceDateTime(
    PreferenceDateTimeFormatter::formatDate('', 'iso') === null,
    'An empty date was accepted.'
);
expectPreferenceDateTime(
    PreferenceDateTimeFormatter::formatDate('2026-03-05', 'unsupported') === null,
    'An unsupported date preference was accepted.'
);

$twelveHour = PreferenceDateTimeFormatter::formatTimestamp(
    '2026-03-05 13:07:00',
    'dmy',
    '12h'
);
expectPreferenceDateTime(
    $twelveHour === [
        'display' => '05/03/2026 1:07 PM',
        'datetime' => '2026-03-05T13:07:00+07:00',
    ],
    '12-hour timestamp formatting or its machine-readable value was incorrect.'
);

$twentyFourHour = PreferenceDateTimeFormatter::formatTimestamp(
    '2026-03-05 00:07:00',
    'iso',
    '24h'
);
expectPreferenceDateTime(
    $twentyFourHour === [
        'display' => '2026-03-05 00:07',
        'datetime' => '2026-03-05T00:07:00+07:00',
    ],
    '24-hour timestamp formatting or its machine-readable value was incorrect.'
);
expectPreferenceDateTime(
    PreferenceDateTimeFormatter::formatTimestamp(null, 'dmy', '24h') === null,
    'A null timestamp was not handled safely.'
);
expectPreferenceDateTime(
    PreferenceDateTimeFormatter::formatTimestamp('2026-02-30 12:00:00', 'iso', '24h') === null,
    'An impossible timestamp date was accepted.'
);
expectPreferenceDateTime(
    PreferenceDateTimeFormatter::formatTimestamp('2026-03-05 25:00:00', 'iso', '24h') === null,
    'An invalid timestamp time was accepted.'
);
expectPreferenceDateTime(
    PreferenceDateTimeFormatter::formatTimestamp('2026-03-05 13:07:00', 'iso', 'unsupported') === null,
    'An unsupported time preference was accepted.'
);

fwrite(STDOUT, "Preference date/time formatter tests passed.\n");
