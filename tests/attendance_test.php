<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

/**
 * Run with:  C:\xampp\php\php.exe tests\attendance_test.php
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

/** Number of attendance rows for a registration (0 = nothing written). */
function attendanceRowCount(int $registrationId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM attendance WHERE registration_id = ?');
    $stmt->execute([$registrationId]);
    return (int)$stmt->fetchColumn();
}

/** First registration id of an event with the given status (null if none). */
function registrationIdByStatus(int $eventId, string $status): ?int
{
    foreach (Registration::findByEvent($eventId) as $row) {
        if ($row['status'] === $status) {
            return (int)$row['id'];
        }
    }
    return null;
}

/** Attendance row of a given user in the list of an event (null if absent from the list). */
function rowOfUser(array $rows, int $userId): ?array
{
    foreach ($rows as $row) {
        if ((int)$row['user_id'] === $userId) {
            return $row;
        }
    }
    return null;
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
check('event 3: no confirmed participant -> empty list', Attendance::findByEvent(3) === []);

// ---- history by user -----------------------------------------------------
$userId  = (int)$list[0]['user_id'];
$history = Attendance::historyByUser($userId);
$ids     = array_column($history, 'event_id');
check('history: contains event 4',           in_array(4, array_map('intval', $ids), true));

// Seed: user 4 is confirmed on events 1, 2 and 4 (his registration on event 3 is pending).
$h4  = Attendance::historyByUser(4);
$id4 = array_map('intval', array_column($h4, 'event_id'));
check('history user 4: events 1, 2, 4 (most recent first)', $id4 === [1, 2, 4]);
check('history user 4: pending registration (event 3) excluded', !in_array(3, $id4, true));
$past4 = array_values(array_filter($h4, fn($r) => (int)$r['event_id'] === 4))[0] ?? null;
check('history user 4: event 4 is past and present = 1', $past4 !== null && $past4['is_past'] === true && $past4['present'] === 1);
$fut4 = array_values(array_filter($h4, fn($r) => (int)$r['event_id'] === 1))[0] ?? null;
check('history user 4: event 1 is upcoming and not marked (null)', $fut4 !== null && $fut4['is_past'] === false && $fut4['present'] === null);

// Each user only sees his own history.
$h6  = Attendance::historyByUser(6);   // pending on event 2, confirmed on event 4 (absent)
check('history user 6: only event 4',        array_map('intval', array_column($h6, 'event_id')) === [4]);
check('history user 6: absent (present = 0)', ($h6[0]['present'] ?? null) === 0);
$h5  = Attendance::historyByUser(5);   // rejected on event 3, confirmed on 1, 2 and 4
check('history user 5: events 1, 2, 4',     array_map('intval', array_column($h5, 'event_id')) === [1, 2, 4]);
check('history user 9: pending/cancelled only -> empty', Attendance::historyByUser(9) === []);
check('history user 7: waitlisted only -> empty',        Attendance::historyByUser(7) === []);
check('history unknown user: empty',                      Attendance::historyByUser(999999) === []);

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

// Every non-confirmed status is refused, for "present" AND "absent", and nothing is written.
$cases = [
    ['pending',    2],
    ['waitlisted', 2],
    ['pending',    3],
    ['rejected',   3],
    ['cancelled',  3],
];
foreach ($cases as [$status, $eventId]) {
    $regId = registrationIdByStatus($eventId, $status);
    if ($regId === null) {
        check("seed has a $status registration on event $eventId", false);
        continue;
    }
    $rPresent = Attendance::mark($regId, true);
    $rAbsent  = Attendance::mark($regId, false);
    check("$status (event $eventId): present refused (409)", $rPresent['ok'] === false && $rPresent['code'] === 409);
    check("$status (event $eventId): absent refused (409)",  $rAbsent['ok'] === false && $rAbsent['code'] === 409);
    check("$status (event $eventId): message mentions 'confirmée'", str_contains($rPresent['message'], 'confirmée'));
    check("$status (event $eventId): no attendance row written",    attendanceRowCount($regId) === 0);
}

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

// present -> absent on a participant who was PRESENT (user 4), marked by organizer 2
$row4 = rowOfUser(Attendance::findByEvent(4), 4);
check('user 4 starts present on event 4',    $row4 !== null && $row4['present'] === 1);

if ($row4 !== null) {
    $regId = (int)$row4['registration_id'];

    $r = Attendance::mark($regId, false, 2);
    check('present -> absent: ok',                         $r['ok'] === true && $r['code'] === 200);
    $after = rowOfUser(Attendance::findByEvent(4), 4);
    check('present -> absent: user 4 is now absent (0)',   $after !== null && $after['present'] === 0);
    check('present -> absent: marked_by = 2',              $after !== null && (int)$after['marked_by'] === 2);
    check('present -> absent: marked_at is set',           $after !== null && $after['marked_at'] !== null);
    check('present -> absent: event 4 has 1 present',      countPresent(Attendance::findByEvent(4)) === 1);
    check('present -> absent: still ONE attendance row',   attendanceRowCount($regId) === 1);
    check('present -> absent: attendance rate = 33.33',    abs(Stats::attendanceRate(4) - 33.33) < 0.001);

    $hAfter = array_values(array_filter(Attendance::historyByUser(4), fn($x) => (int)$x['event_id'] === 4))[0] ?? null;
    check('present -> absent: history of user 4 shows absent', $hAfter !== null && $hAfter['present'] === 0);

    // absent -> present again
    $r = Attendance::mark($regId, true, 2);
    $back = rowOfUser(Attendance::findByEvent(4), 4);
    check('absent -> present: ok and back to present',     $r['ok'] === true && $back !== null && $back['present'] === 1);
    check('absent -> present: event 4 has 2 present',      countPresent(Attendance::findByEvent(4)) === 2);
}

$pdo->rollBack();

check('rollback: attendance rate event 4 still 66.67', abs(Stats::attendanceRate(4) - 66.67) < 0.001);
$rowBack = rowOfUser(Attendance::findByEvent(4), 4);
check('rollback: user 4 is present again',             $rowBack !== null && $rowBack['present'] === 1);

echo PHP_EOL . 'Done.' . PHP_EOL;