<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

/**
 * Run with:  /mnt/c/xampp/php/php.exe tests/registration_test.php
 * Needs a freshly imported seed.sql (schema.sql, then seed.sql).
 * The seed dates are relative to the import day: events 1-3 are in the future, event 4 is past.
 * The script restores what it changes; re-import seed.sql afterwards anyway.
 */
require __DIR__ . '/../models/Registration.php';
require_once __DIR__ . '/../models/Event.php';
require_once __DIR__ . '/../models/User.php';

function check(string $label, bool $ok): void
{
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . PHP_EOL;
}

// registered_at of the freshly imported seed, captured before any change,
// so the restores below never hard-code a date.
$seedRegisteredAt = [];
foreach (db()->query('SELECT id, registered_at FROM registrations')->fetchAll() as $seedRow) {
    $seedRegisteredAt[(int)$seedRow['id']] = $seedRow['registered_at'];
}

/** Puts a seed registration back to its original status and registered_at. */
function restore_registration(int $id, string $status): void
{
    global $seedRegisteredAt;

    db()->prepare('UPDATE registrations SET status = ?, registered_at = ? WHERE id = ?')
        ->execute([$status, $seedRegisteredAt[$id], $id]);
}

// ---- seat counting -------------------------------------------------------
check('seatsTaken event 1 = 3 (2 confirmed + 1 pending)', Registration::seatsTaken(1) === 3);
check('seatsTaken event 2 = 3 (full)',                    Registration::seatsTaken(2) === 3);
check('seatsTaken event 3 = 1',                           Registration::seatsTaken(3) === 1);
check('countConfirmed event 1 = 2',                       Registration::countConfirmed(1) === 2);
check('countConfirmed event 2 = 2',                       Registration::countConfirmed(2) === 2);
check('countConfirmed event 3 = 0',                       Registration::countConfirmed(3) === 0);

// ---- finders -------------------------------------------------------------
$r = Registration::findByUserAndEvent(4, 2);
check('findByUserAndEvent(4, 2) is confirmed',            $r !== null && $r['status'] === 'confirmed');
check('findByUserAndEvent returns null when none',        Registration::findByUserAndEvent(7, 1) === null);

$list = Registration::findByUser(4);
check('findByUser(4) returns 4 rows',                     count($list) === 4);
$eventDates = array_column($list, 'event_date');
$datesDesc  = $eventDates;
rsort($datesDesc);
check(
    'findByUser lists the newest event first',
    $eventDates !== [] && $eventDates === $datesDesc
);
check('past event is flagged is_past',                    count($list) === 4 && (int)$list[3]['is_past'] === 1);

// ---- refusals ------------------------------------------------------------
$res = Registration::register(4, 1);
check('already registered is refused (409)',              !$res['ok'] && $res['code'] === 409);

$res = Registration::register(5, 3);
check('rejected user cannot register again (409)',        !$res['ok'] && $res['code'] === 409);

$res = Registration::register(9, 2);
$waitRow = Registration::findByUserAndEvent(9, 2);
check(
    'full event puts the registration on the waiting list',
    $res['ok'] && $waitRow !== null && $waitRow['status'] === 'waitlisted'
);
check(
    'the new user is last in the queue (position 3)',
    $waitRow !== null && Registration::waitlistPosition((int)$waitRow['id']) === 3
);
check('the waitlist position is in the message', str_contains($res['message'], 'liste d\'attente'));
if ($waitRow !== null) {
    db()->prepare('DELETE FROM registrations WHERE id = ?')->execute([(int)$waitRow['id']]);
}

$res = Registration::register(7, 4);
check('past event refuses the registration',              !$res['ok'] && str_contains($res['message'], 'passé'));

$res = Registration::register(7, 999);
check('unknown event gives 404',                          !$res['ok'] && $res['code'] === 404);

// ---- a new registration (user 7 on event 1), then clean up ----------------
$res = Registration::register(7, 1);
$new = Registration::findByUserAndEvent(7, 1);
check('new registration is created as pending',           $res['ok'] && $new !== null && $new['status'] === 'pending');
check('seatsTaken event 1 is now 4',                      Registration::seatsTaken(1) === 4);
if ($new !== null) {
    db()->prepare('DELETE FROM registrations WHERE id = ?')->execute([(int)$new['id']]);
}

// ---- re-registering after a cancellation reuses the row (user 9, event 3, row 11)
$res = Registration::register(9, 3);
$row = Registration::findByUserAndEvent(9, 3);
check(
    'cancelled user can register again, same row reused',
    $res['ok'] && $row !== null && (int)$row['id'] === 11 && $row['status'] === 'pending'
);
restore_registration(11, 'cancelled');

// ---- cancellation --------------------------------------------------------
$res = Registration::cancel(4, 14);     // registration 14 belongs to user 6
check("cannot cancel another user's registration (403)",  !$res['ok'] && $res['code'] === 403);

$res = Registration::cancel(4, 999);
check('unknown registration gives 404',                   !$res['ok'] && $res['code'] === 404);

$res = Registration::cancel(9, 11);     // already cancelled
check('already cancelled cannot be cancelled again',      !$res['ok'] && $res['code'] === 409);

$res = Registration::cancel(5, 10);     // rejected
check('rejected cannot be cancelled',                     !$res['ok'] && $res['code'] === 409);

$res = Registration::cancel(4, 12);     // confirmed, but event 4 is past
check('cancellation refused for a past event',            !$res['ok'] && $res['code'] === 409);

$res = Registration::cancel(4, 9);      // pending, event 3
$after = Registration::findById(9);
check('owner can cancel a pending registration',          $res['ok'] && $after !== null && $after['status'] === 'cancelled');
check('cancelling frees the seat (event 3: 1 -> 0)',      Registration::seatsTaken(3) === 0);
restore_registration(9, 'pending');   // restore the seed

// ---- waiting list: positions, promotion, no queue jumping -----------------
check('waitlistPosition(7) = 1', Registration::waitlistPosition(7) === 1);
check('waitlistPosition(8) = 2', Registration::waitlistPosition(8) === 2);
check('waitlistPosition is null for a confirmed row', Registration::waitlistPosition(4) === null);
check('waitlistPositionsForUser(7) is [7 => 1]', Registration::waitlistPositionsForUser(7) === [7 => 1]);
check('waitlistPositionsForUser(8) is [8 => 2]', Registration::waitlistPositionsForUser(8) === [8 => 2]);

// cancelling a confirmed registration frees a seat: the oldest waiter is promoted
$res = Registration::cancel(4, 4);      // row 4: user 4, confirmed, event 2
$r7 = Registration::findById(7);
$r8 = Registration::findById(8);
check('owner can cancel a confirmed registration',        $res['ok']);
check('oldest waiter (7) is promoted to pending',         $r7 !== null && $r7['status'] === 'pending');
check('promotion keeps the original registered_at',       $r7 !== null && $r7['registered_at'] === $seedRegisteredAt[7]);
check('next waiter (8) is now position 1',                Registration::waitlistPosition(8) === 1);
check('seats taken stay at 3 after a promotion',          Registration::seatsTaken(2) === 3);
restore_registration(4, 'confirmed');                                                                // restore
restore_registration(7, 'waitlisted');

// cancelling a waitlisted registration frees no seat: nobody is promoted
$res = Registration::cancel(8, 8);      // row 8: user 8, waitlisted
$r8 = Registration::findById(8);
check('owner can cancel a waitlisted registration',       $res['ok'] && $r8 !== null && $r8['status'] === 'cancelled');
check('cancelling a waiter promotes nobody',              (Registration::findById(7)['status'] ?? null) === 'waitlisted');
check('no seat was freed (still 3)',                      Registration::seatsTaken(2) === 3);
restore_registration(8, 'waitlisted');

// a free seat does not let a newcomer jump the queue while someone waits
db()->exec("UPDATE registrations SET status = 'waitlisted' WHERE id = 11");   // event 3: 1 seat taken, 1 waiter
$res = Registration::register(7, 3);
$jump = Registration::findByUserAndEvent(7, 3);
check(
    'free seat but someone waitlisted: newcomer is waitlisted',
    $res['ok'] && $jump !== null && $jump['status'] === 'waitlisted'
);
check(
    'newcomer goes after the existing waiter (position 2)',
    $jump !== null && Registration::waitlistPosition((int)$jump['id']) === 2
);
if ($jump !== null) {
    db()->prepare('DELETE FROM registrations WHERE id = ?')->execute([(int)$jump['id']]);
}
restore_registration(11, 'cancelled');

// a capacity increase frees two seats: a standalone promoteNext() promotes two people
db()->exec('UPDATE events SET max_capacity = 5 WHERE id = 2');
$promoted = Registration::promoteNext(2);
$r7 = Registration::findById(7);
$r8 = Registration::findById(8);
check('a capacity increase promotes the two oldest waiters', $promoted === [7, 8]);
check(
    'both promoted registrations are pending',
    $r7 !== null && $r8 !== null && $r7['status'] === 'pending' && $r8['status'] === 'pending'
);
check('event 2 is full again (5 / 5)',                    Registration::seatsTaken(2) === 5);
check('a second promoteNext() call promotes nobody',      Registration::promoteNext(2) === []);
db()->exec('UPDATE events SET max_capacity = 3 WHERE id = 2');                                         // restore
restore_registration(7, 'waitlisted');
restore_registration(8, 'waitlisted');

// ---- registration management: findByEvent, confirm, reject -----------------
$rows = Registration::findByEvent(2);
$byId = [];
foreach ($rows as $row) {
    $byId[(int)$row['id']] = $row;
}
$waitlistedOrder = [];
foreach ($rows as $row) {
    if ($row['status'] === 'waitlisted') {
        $waitlistedOrder[] = (int)$row['id'];
    }
}
check('findByEvent(2) returns 5 registrations',              count($rows) === 5);
check(
    'findByEvent exposes the participant name and e-mail',
    ($byId[7]['user_name'] ?? '') === 'Participant Quatre' && ($byId[7]['user_email'] ?? '') === 'p4@ensa.test'
);
check(
    'findByEvent gives waitlist positions 1 and 2',
    ($byId[7]['waitlist_position'] ?? null) === 1 && ($byId[8]['waitlist_position'] ?? null) === 2
);
check('waitlisted rows are listed in queue order',           $waitlistedOrder === [7, 8]);

// confirm: only from pending
$res = Registration::confirm(6);        // row 6: user 6, pending, event 2
$r6 = Registration::findById(6);
check('confirm turns a pending registration into confirmed', $res['ok'] && $r6 !== null && $r6['status'] === 'confirmed');
db()->exec("UPDATE registrations SET status = 'pending' WHERE id = 6");                               // restore

$res = Registration::confirm(4);        // already confirmed
check('confirm refuses a confirmed registration (409)',      !$res['ok'] && $res['code'] === 409);
$res = Registration::confirm(11);       // cancelled
check('confirm refuses a cancelled registration (409)',      !$res['ok'] && $res['code'] === 409);
$res = Registration::confirm(10);       // rejected
check('confirm refuses a rejected registration (409)',       !$res['ok'] && $res['code'] === 409);
$res = Registration::confirm(12);       // event 4 is past
check(
    'confirm is refused on a past event (409)',
    !$res['ok'] && $res['code'] === 409 && str_contains($res['message'], 'passé')
);

// reject a pending row: the oldest waiter (7) is promoted
$res = Registration::reject(6);         // pending, event 2
$r6 = Registration::findById(6);
$r7 = Registration::findById(7);
check('reject turns a pending registration into rejected',   $res['ok'] && $r6 !== null && $r6['status'] === 'rejected');
check('rejecting a pending registration promotes the oldest waiter',
    $r7 !== null && $r7['status'] === 'pending');
check('seats taken stay at 3 after that promotion',          Registration::seatsTaken(2) === 3);
restore_registration(6, 'pending');                                                                  // restore
restore_registration(7, 'waitlisted');

// reject a confirmed row: same promotion
$res = Registration::reject(4);         // confirmed, event 2
check(
    'rejecting a confirmed registration promotes the oldest waiter',
    $res['ok'] && (Registration::findById(7)['status'] ?? null) === 'pending'
);
restore_registration(4, 'confirmed');                                                                // restore
restore_registration(7, 'waitlisted');

// reject a waitlisted row: nobody is promoted
$res = Registration::reject(8);         // waitlisted, event 2
check(
    'rejecting a waitlisted registration promotes nobody',
    $res['ok'] && (Registration::findById(8)['status'] ?? null) === 'rejected'
        && (Registration::findById(7)['status'] ?? null) === 'waitlisted'
);
check('no seat was freed by rejecting a waiter',             Registration::seatsTaken(2) === 3);
restore_registration(8, 'waitlisted');

$res = Registration::reject(11);        // cancelled
check('reject refuses a cancelled registration (409)',       !$res['ok'] && $res['code'] === 409);
$res = Registration::reject(10);        // rejected
check('reject refuses a rejected registration (409)',        !$res['ok'] && $res['code'] === 409);
$res = Registration::reject(12);        // event 4 is past
check(
    'reject is refused on a past event (409)',
    !$res['ok'] && $res['code'] === 409 && str_contains($res['message'], 'passé')
);

// Event::canManage matrix (event 1 belongs to organizer 2)
$event1 = Event::findById(1);
check(
    'canManage: the owner organizer manages event 1',
    $event1 !== null && Event::canManage($event1, ['id' => 2, 'role' => 'organizer']) === true
);
check(
    'canManage: another organizer does not manage event 1',
    $event1 !== null && Event::canManage($event1, ['id' => 3, 'role' => 'organizer']) === false
);
check(
    'canManage: an admin always manages',
    $event1 !== null && Event::canManage($event1, ['id' => 1, 'role' => 'admin']) === true
);
check(
    'canManage: a participant never manages',
    $event1 !== null && Event::canManage($event1, ['id' => 4, 'role' => 'participant']) === false
);

// ---- admin deletes a participant: the freed seat goes to the oldest waiter ----
// Temporary event (max 1) and two temporary users: the seed rows are left untouched.
$deletedUserId = User::create('Temp A', 'temp.a@ensa.test', 'Test1234!');
$waiterUserId  = User::create('Temp B', 'temp.b@ensa.test', 'Test1234!');
$deleteEventId = Event::create([
    'title'        => 'Test suppression de compte',
    'description'  => '',
    'event_date'   => date('Y-m-d', strtotime('+30 days')),
    'event_time'   => '08:00:00',
    'venue_id'     => 1,
    'max_capacity' => 1,
], 2);
Registration::register($deletedUserId, $deleteEventId);
Registration::register($waiterUserId, $deleteEventId);

$waiterBefore = Registration::findByUserAndEvent($waiterUserId, $deleteEventId);
check(
    'temp event (max 1): the second user is waitlisted',
    $waiterBefore !== null && $waiterBefore['status'] === 'waitlisted'
);

User::delete($deletedUserId);   // exactly what an admin does from admin_users.php

$waiterAfter = Registration::findByUserAndEvent($waiterUserId, $deleteEventId);
check(
    'deleting a participant deletes their registration',
    Registration::findByUserAndEvent($deletedUserId, $deleteEventId) === null
);
check(
    'the freed seat promotes the oldest waiter',
    $waiterAfter !== null && $waiterAfter['status'] === 'pending'
);
check('seats taken stay at the capacity (1 / 1)', Registration::seatsTaken($deleteEventId) === 1);

// cleanup: the second user, then the temporary event
User::delete($waiterUserId);
Event::delete($deleteEventId);

echo PHP_EOL . 'Done. Re-import sql/seed.sql to be sure the data is back to its original state.' . PHP_EOL;
