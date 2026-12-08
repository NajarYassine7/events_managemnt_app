<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

/**
 * Run with:  C:\xampp\php\php.exe tests/event_test.php   (MySQL doit tourner)
 * Les données de test sont créées dans une transaction annulée à la fin :
 * la base reste inchangée.
 */
require __DIR__ . '/../models/Event.php';

function check(string $label, bool $ok): void
{
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . PHP_EOL;
}

// ---- aides pour fabriquer des données de test ----------------------------
function make_user(string $role): int
{
    $stmt = db()->prepare(
        'INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute(['Test ' . $role, 'test_' . uniqid('', true) . '@example.test', 'x', $role]);
    return (int)db()->lastInsertId();
}

function make_venue(int $capacity): int
{
    $stmt = db()->prepare('INSERT INTO venues (name, address, capacity) VALUES (?, ?, ?)');
    $stmt->execute(['Lieu test ' . uniqid(), 'Adresse test', $capacity]);
    return (int)db()->lastInsertId();
}

/** Insère un événement SANS validation : permet de créer aussi des événements passés. */
function make_event(int $venueId, int $organizerId, string $date, string $time, int $capacity, string $title = 'Événement test'): int
{
    return Event::create([
        'title'        => $title,
        'description'  => 'Description',
        'event_date'   => $date,
        'event_time'   => $time,
        'venue_id'     => $venueId,
        'max_capacity' => $capacity,
    ], $organizerId);
}

function make_registration(int $userId, int $eventId, string $status): void
{
    $stmt = db()->prepare('INSERT INTO registrations (user_id, event_id, status) VALUES (?, ?, ?)');
    $stmt->execute([$userId, $eventId, $status]);
}

/** Données de formulaire valides ; $overrides remplace certains champs. */
function valid_data(int $venueId, array $overrides = []): array
{
    return $overrides + [
        'title'        => 'Conférence test',
        'description'  => 'Une description',
        'event_date'   => date('Y-m-d', strtotime('+30 days')),
        'event_time'   => '10:00',
        'venue_id'     => (string)$venueId,
        'max_capacity' => '10',
    ];
}

/** Liste des id d'un résultat de search() ou upcoming(). */
function ids(array $rows): array
{
    return array_map(fn(array $r): int => (int)$r['id'], $rows);
}

// ---- préparation : tout est annulé à la fin ------------------------------
$pdo = db();
$pdo->beginTransaction();

$organizerId = make_user('organizer');
$venueId     = make_venue(50);
$past        = date('Y-m-d', strtotime('-3 days'));
$tomorrow    = date('Y-m-d', strtotime('+1 day'));
$in2days     = date('Y-m-d', strtotime('+2 days'));

// ---- validate() ----------------------------------------------------------
check('validate: données valides, aucune erreur', Event::validate(valid_data($venueId)) === []);
check('validate: titre vide refusé',
    isset(Event::validate(valid_data($venueId, ['title' => '']))['title']));
check('validate: date passée refusée',
    isset(Event::validate(valid_data($venueId, ['event_date' => $past]))['event_date']));
check('validate: capacité 0 refusée',
    isset(Event::validate(valid_data($venueId, ['max_capacity' => '0']))['max_capacity']));
check('validate: capacité > lieu refusée',
    isset(Event::validate(valid_data($venueId, ['max_capacity' => '51']))['max_capacity']));
check('validate: capacité = lieu acceptée',
    !isset(Event::validate(valid_data($venueId, ['max_capacity' => '50']))['max_capacity']));
check('validate: lieu inexistant refusé',
    isset(Event::validate(valid_data($venueId, ['venue_id' => '999999999']))['venue_id']));

// lieu déjà réservé
$bookedDate = date('Y-m-d', strtotime('+40 days'));
$bookedId   = make_event($venueId, $organizerId, $bookedDate, '14:00', 10);
$same       = ['event_date' => $bookedDate, 'event_time' => '14:00'];
check('validate: lieu déjà réservé refusé (création)',
    isset(Event::validate(valid_data($venueId, $same))['venue_id']));
check('validate: modifier le même événement, pas de conflit avec lui-même',
    !isset(Event::validate(valid_data($venueId, $same), $bookedId)['venue_id']));
check('validate: même lieu, autre heure, accepté',
    !isset(Event::validate(valid_data($venueId, ['event_date' => $bookedDate, 'event_time' => '16:00']))['venue_id']));

// capacité sous les places prises (pending + confirmed ; waitlisted ne compte pas)
$seatDate    = date('Y-m-d', strtotime('+50 days'));
$seatEventId = make_event($venueId, $organizerId, $seatDate, '09:00', 5);
make_registration(make_user('participant'), $seatEventId, 'pending');
make_registration(make_user('participant'), $seatEventId, 'confirmed');
make_registration(make_user('participant'), $seatEventId, 'waitlisted');
$seat = ['event_date' => $seatDate, 'event_time' => '09:00'];
check('validate: capacité sous les places prises refusée',
    isset(Event::validate(valid_data($venueId, $seat + ['max_capacity' => '1']), $seatEventId)['max_capacity']));
check("validate: capacité = places prises acceptée (la liste d'attente ne compte pas)",
    !isset(Event::validate(valid_data($venueId, $seat + ['max_capacity' => '2']), $seatEventId)['max_capacity']));

// ---- create() / update() / delete() --------------------------------------
$id    = Event::create(valid_data($venueId, ['title' => 'Atelier créé']), $organizerId);
$event = Event::findById($id);
check('create: événement retrouvé',        $event !== null);
check('create: titre enregistré',          $event !== null && $event['title'] === 'Atelier créé');
check('create: organisateur enregistré',   $event !== null && (int)$event['organizer_id'] === $organizerId);

Event::update($id, valid_data($venueId, ['title' => 'Atelier modifié', 'max_capacity' => '20']));
$event = Event::findById($id);
check('update: titre modifié',             $event !== null && $event['title'] === 'Atelier modifié');
check('update: capacité modifiée',         $event !== null && (int)$event['max_capacity'] === 20);

check('registrationCount: 0 sans inscription', Event::registrationCount($id) === 0);
make_registration(make_user('participant'), $id, 'pending');
check('registrationCount: compte les inscriptions', Event::registrationCount($id) === 1);

Event::delete($id);
check('delete: événement supprimé',        Event::findById($id) === null);
check('delete: inscriptions supprimées en cascade', Event::registrationCount($id) === 0);

// ---- canManage() ---------------------------------------------------------
$ev = ['organizer_id' => 5];
check('canManage: admin',                  Event::canManage($ev, ['id' => 1, 'role' => 'admin']) === true);
check('canManage: organisateur propriétaire', Event::canManage($ev, ['id' => 5, 'role' => 'organizer']) === true);
check('canManage: autre organisateur',     Event::canManage($ev, ['id' => 6, 'role' => 'organizer']) === false);
check('canManage: participant',            Event::canManage($ev, ['id' => 5, 'role' => 'participant']) === false);
check('canManage: utilisateur null',       Event::canManage($ev, null) === false);

// ---- upcoming() ----------------------------------------------------------
$pastId   = make_event($venueId, $organizerId, $past,     '09:00', 10, 'Passé');
$laterId  = make_event($venueId, $organizerId, $in2days,  '09:00', 10, 'Dans 2 jours');
$soonerId = make_event($venueId, $organizerId, $tomorrow, '09:00', 10, 'Demain');

$upcoming = ids(Event::upcoming(1000));
check('upcoming: exclut les événements passés', !in_array($pastId, $upcoming, true));
check('upcoming: inclut les événements à venir',
    in_array($soonerId, $upcoming, true) && in_array($laterId, $upcoming, true));
check('upcoming: ordre chronologique',
    array_search($soonerId, $upcoming, true) < array_search($laterId, $upcoming, true));
check('upcoming: respecte la limite', count(Event::upcoming(1)) <= 1);

// ---- search() / countSearch() -------------------------------------------
$f = ['venue_id' => $venueId];
check('countSearch = nombre de lignes de search', Event::countSearch($f) === count(Event::search($f)));
check('search: when=upcoming exclut le passé',
    !in_array($pastId, ids(Event::search($f + ['when' => 'upcoming'])), true));
$pastIds = ids(Event::search($f + ['when' => 'past']));
check('search: when=past inclut le passé et exclut le futur',
    in_array($pastId, $pastIds, true) && !in_array($soonerId, $pastIds, true));
check('search: pagination (limite 1)', count(Event::search($f, 1, 0)) === 1);
$found = Event::search($f + ['q' => 'Demain']);
check('search: filtre par mot-clé', count($found) === 1 && (int)$found[0]['id'] === $soonerId);
check("search: saisie malveillante sans effet", Event::search($f + ['q' => "' OR '1'='1"]) === []);

// ---- fin : tout est annulé -----------------------------------------------
$pdo->rollBack();
check('rollback: les données de test ont disparu', Event::findById($bookedId) === null);

echo PHP_EOL . 'Done.' . PHP_EOL;