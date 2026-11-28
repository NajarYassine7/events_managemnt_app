<?php

declare(strict_types=1);

/**
 * Run with:  /mnt/c/xampp/php/php.exe tests/stats_test.php
 * (ou sous Windows : C:\xampp\php\php.exe tests\stats_test.php)
 * Needs a freshly imported seed.sql (schema.sql, then seed.sql).
 * Assumes the seed dates: events 1-3 in the future (the earliest is 2026-12-05), event 4 in the past.
 * Read-only: this script changes nothing in the database.
 */
require __DIR__ . '/../models/Stats.php';

function check(string $label, bool $ok): void
{
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . PHP_EOL;
}

function same(?float $a, ?float $b): bool
{
    if ($a === null || $b === null) {
        return $a === $b;
    }
    return abs($a - $b) < 0.001;
}

// ---- number of events ----------------------------------------------------
$c = Stats::countEvents();
check('total events = 4',     $c['total'] === 4);
check('upcoming events = 3',  $c['upcoming'] === 3);
check('past events = 1',      $c['past'] === 1);

// ---- registrations by event and status -----------------------------------
$r = Stats::registrationsByEvent();
check('4 events listed',                           count($r) === 4);
check('event 1: 2 confirmed, 1 pending',           $r[1]['statuses']['confirmed'] === 2 && $r[1]['statuses']['pending'] === 1);
check('event 1: total 3',                          $r[1]['total'] === 3);
check('event 2: 2 confirmed, 1 pending, 2 waitlisted',
    $r[2]['statuses']['confirmed'] === 2 && $r[2]['statuses']['pending'] === 1 && $r[2]['statuses']['waitlisted'] === 2);
check('event 2: total 5',                          $r[2]['total'] === 5);
check('event 3: pending, rejected, cancelled = 1 each',
    $r[3]['statuses']['pending'] === 1 && $r[3]['statuses']['rejected'] === 1 && $r[3]['statuses']['cancelled'] === 1);
check('event 4: 3 confirmed',                      $r[4]['statuses']['confirmed'] === 3);
check('missing statuses are 0 (event 4 waitlisted)', $r[4]['statuses']['waitlisted'] === 0);

// ---- fill rates (confirmed / max_capacity) -------------------------------
$rates = [];
foreach (Stats::fillRates() as $row) {
    $rates[$row['event_id']] = $row['rate'];
}
check('fill rate event 1 = 1.33 (2/150)',   same($rates[1] ?? null, 1.33));
check('fill rate event 2 = 66.67 (2/3)',    same($rates[2] ?? null, 66.67));
check('fill rate event 3 = 0 (0/20)',       same($rates[3] ?? null, 0.0));
check('fill rate event 4 = 3 (3/100)',      same($rates[4] ?? null, 3.0));

// ---- top events (pending + confirmed + waitlisted) -----------------------
$top = Stats::topEvents();
check('top: event 2 first with 5',          $top[0]['event_id'] === 2 && $top[0]['total'] === 5);
check('top: order is 2, 1, 4, 3',           array_column($top, 'event_id') === [2, 1, 4, 3]);
check('top: limit 2 returns 2 rows',        count(Stats::topEvents(2)) === 2);

// ---- attendance rate (present / confirmed) -------------------------------
check('attendance event 4 = 66.67 (2/3)',   same(Stats::attendanceRate(4), 66.67));
check('attendance event 1 = 0 (nobody marked present yet)', same(Stats::attendanceRate(1), 0.0));
check('attendance event 3 = null (no confirmed)',          Stats::attendanceRate(3) === null);

echo PHP_EOL . 'Done.' . PHP_EOL;