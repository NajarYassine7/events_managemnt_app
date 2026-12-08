<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

/**
 * Run with:  /mnt/c/xampp/php/php.exe tests/attendance_test.php
 * Needs a freshly imported seed.sql. Event 4 (past): 3 confirmed, 3 attendance rows (2 present, 1 absent).
 * Writes happen inside a transaction that is rolled back: the database is left unchanged.
 */
require __DIR__ . '/../models/Attendance.php';
require __DIR__ . '/../models/Stats.php';

function check(string $label, bool $ok): void
{
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . PHP_EOL;
}

function countPresent(array $rows): int
{
    return count(array_filter($rows, fn($r) => $r['present'] === 1));
}

// ---- list by event (read only) -------------------------------------------
$list = Attendance::findByEvent(4);
check('event 4: 3 confirmed participants',   count($list) === 3);
check('event 4: 3 attendance rows marked',   count(array_filter($list, fn($r) => $r['present'] !== null)) === 3);
check('event 4: 2 present',                  countPresent($list) === 2);
check('event 4 info: title and venue found', (Attendance::eventInfo(4)['venue_name'] ?? '') !== '');
check('unknown event: no info',              Attendance::eventInfo(999999) === null);
check('event 1: confirmed listed, none marked yet',
    count(Attendance::findByEvent(1)) === 2
    && count(array_filter(Attendance::findByEvent(1), fn($r) => $r['present'] !== null)) === 0);

// ---- history by user -----------------------------------------------------
$userId  = (int)$list[0]['user_id'];
$history = Attendance::historyByUser($userId);
$ids     = array_column($history, 'event_id');
check('history: contains event 4',           in_array(4, array_map('intval', $ids), true));

// ---- refusals (nothing is written) ---------------------------------------
check('unknown registration: 404',           Attendance::mark(999999, true)['code'] === 404);

$futureConfirmed = null;
foreach (Registration::findByEvent(1) as $row) {
    if ($row['status'] === 'confirmed') { $futureConfirmed = (int)$row['id']; break; }
}
check('future event: refused (409)',         $futureConfirmed !== null && Attendance::mark($futureConfirmed, true)['code'] === 409);

$pendingId = null;
foreach (Registration::findByEvent(3) as $row) {
    if ($row['status'] === 'pending') { $pendingId = (int)$row['id']; break; }
}
check('not confirmed: refused (409)',        $pendingId !== null && Attendance::mark($pendingId, true)['code'] === 409);

// ---- writes, rolled back at the end --------------------------------------
$pdo = db();
$pdo->beginTransaction();

$absent = null;
foreach ($list as $row) {
    if ($row['present'] === 0) { $absent = (int)$row['registration_id']; break; }
}
check('seed has one absent participant',     $absent !== null);

if ($absent !== null) {
    $r = Attendance::mark($absent, true, null);
    check('mark present: ok',                $r['ok'] === true);
    check('event 4: now 3 present',          countPresent(Attendance::findByEvent(4)) === 3);

    $r = Attendance::mark($absent, false, null);
    check('mark absent again: ok',           $r['ok'] === true);
    check('event 4: back to 2 present',      countPresent(Attendance::findByEvent(4)) === 2);
}

$pdo->rollBack();

check('rollback: attendance rate event 4 still 66.67', abs(Stats::attendanceRate(4) - 66.67) < 0.001);

echo PHP_EOL . 'Done.' . PHP_EOL;