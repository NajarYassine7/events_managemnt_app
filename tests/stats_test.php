<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

/**
 * Run with:  C:\xampp\php\php.exe tests\stats_test.php
 * Needs a freshly imported seed.sql (schema.sql, then seed.sql).
 * Assumes the seed dates: events 1-3 in the future, event 4 in the past (relative to the import day).
 * The empty-data cases at the end write inside a transaction that is rolled back:
 * the database is left unchanged.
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

// ---- registrations by month ----------------------------------------------
$m                = Stats::registrationsByMonth();
$months           = array_column($m, 'month');
$sortedMonths     = $months;
sort($sortedMonths);
$allRegistrations = array_sum(array_column($r, 'total'));   // $r = registrationsByEvent() plus haut

check('by month: at least one month',                count($m) >= 1);
check('by month: total = all registrations',         array_sum(array_column($m, 'total')) === $allRegistrations);
check('by month: format YYYY-MM',
    count(array_filter($months, fn($x) => preg_match('/^\d{4}-\d{2}$/', $x) === 1)) === count($months));
check('by month: sorted oldest first, no duplicate', $months === $sortedMonths && $months === array_values(array_unique($months)));

// Valeurs du seed : 14 inscriptions, réparties sur les jours qui précèdent l'import.
// Le nombre de mois couverts dépend donc de la date d'import : on le calcule en SQL
// au lieu de supposer que tout tombe dans un seul mois.
$expectedMonths = (int)db()->query(
    "SELECT COUNT(DISTINCT DATE_FORMAT(registered_at, '%Y-%m')) FROM registrations"
)->fetchColumn();
check('by month: seed total = 14',                   array_sum(array_column($m, 'total')) === 14);
check('by month: every registration month is listed', count($m) === $expectedMonths);

// ===========================================================================
// ---- cas sans aucune inscription (pas de division par zéro) ---------------
// Tout est fait dans une transaction annulée à la fin : la base reste inchangée.
// ===========================================================================
$pdo = db();
$pdo->beginTransaction();

try {
    // --- A) un événement neuf, sans aucune inscription ---------------------
    $pdo->prepare(
        "INSERT INTO events (title, description, event_date, event_time, venue_id, max_capacity, organizer_id)
         VALUES ('Événement vide', 'Aucune inscription', DATE_ADD(CURDATE(), INTERVAL 20 DAY), '10:00:00', 1, 10, 2)"
    )->execute();
    $newId = (int)$pdo->lastInsertId();

    $byEvent = Stats::registrationsByEvent();
    check('empty event: listed in registrationsByEvent', isset($byEvent[$newId]));
    check('empty event: total = 0',                      ($byEvent[$newId]['total'] ?? -1) === 0);
    check('empty event: every status = 0',
        isset($byEvent[$newId]) && array_sum($byEvent[$newId]['statuses']) === 0);

    $emptyRate = null;
    foreach (Stats::fillRates() as $row) {
        if ($row['event_id'] === $newId) { $emptyRate = $row['rate']; }
    }
    check('empty event: fill rate = 0 (0/10), no crash', same($emptyRate, 0.0));

    $topAll = Stats::topEvents(10);
    $last   = end($topAll);
    check('empty event: appears last in top with 0',     $last['event_id'] === $newId && $last['total'] === 0);
    check('empty event: attendance rate = null',         Stats::attendanceRate($newId) === null);
    check('empty event: counted as upcoming',            Stats::countEvents()['upcoming'] === 4);

    // --- B) base sans AUCUNE inscription (événements conservés) ------------
    $pdo->exec('DELETE FROM attendance');
    $pdo->exec('DELETE FROM registrations');

    $byEvent = Stats::registrationsByEvent();
    check('no registration: events still listed (5)',    count($byEvent) === 5);
    check('no registration: all totals = 0',             array_sum(array_column($byEvent, 'total')) === 0);
    check('no registration: all fill rates = 0',
        count(array_filter(Stats::fillRates(), fn($x) => same($x['rate'], 0.0))) === 5);
    check('no registration: top totals all 0',           array_sum(array_column(Stats::topEvents(10), 'total')) === 0);
    check('no registration: attendance event 4 = null',  Stats::attendanceRate(4) === null);
    check('no registration: by month = empty list',      Stats::registrationsByMonth() === []);

    // --- C) base sans aucun événement -------------------------------------
    $pdo->exec('DELETE FROM events');

    $c0 = Stats::countEvents();
    check('no event: counts are all 0',                  $c0 === ['total' => 0, 'upcoming' => 0, 'past' => 0]);
    check('no event: registrationsByEvent = []',         Stats::registrationsByEvent() === []);
    check('no event: fillRates = []',                    Stats::fillRates() === []);
    check('no event: topEvents = []',                    Stats::topEvents() === []);
    check('no event: attendanceRate = null',             Stats::attendanceRate(1) === null);
} catch (Throwable $e) {
    check('no exception on empty data: ' . $e->getMessage(), false);
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

// la base est revenue à l'état du seed
check('rollback: 4 events again',                 Stats::countEvents()['total'] === 4);
check('rollback: 14 registrations again',         array_sum(array_column(Stats::registrationsByEvent(), 'total')) === 14);
check('rollback: attendance event 4 = 66.67',     same(Stats::attendanceRate(4), 66.67));

echo PHP_EOL . 'Done.' . PHP_EOL;