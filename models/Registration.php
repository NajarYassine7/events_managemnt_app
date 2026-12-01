<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';

/**
 * Registration model: all SQL for the `registrations` table lives here.
 *
 * Seats taken = pending + confirmed (same rule as the class diagram).
 * When the event is full (or someone is already waiting), a registration is 'waitlisted'.
 * The queue is ordered by (registered_at, id); a freed seat promotes the oldest waiter to
 * 'pending' inside the same transaction (Registration::promoteNext()).
 *
 * Lock order, always the same to avoid deadlocks: the EVENT row first, then the registration row.
 * "Past" is decided by MySQL (NOW()), so PHP and MySQL can never disagree about the time zone.
 */
class Registration
{
    private const COLUMNS = 'id, user_id, event_id, status, registered_at, updated_at';

    /** Statuses for which a cancellation is still possible. */
    private const CANCELLABLE = ['pending', 'confirmed', 'waitlisted'];

    // ------------------------------------------------------------------
    // Display helpers
    // ------------------------------------------------------------------

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'pending'    => 'En attente de validation',
            'confirmed'  => 'Confirmée',
            'waitlisted' => "Liste d'attente",
            'cancelled'  => 'Annulée',
            'rejected'   => 'Refusée',
            default      => $status,
        };
    }

    /** Can the owner still cancel a registration with this status? */
    public static function canCancel(string $status, bool $eventIsPast): bool
    {
        return !$eventIsPast && in_array($status, self::CANCELLABLE, true);
    }

    // ------------------------------------------------------------------
    // Queries
    // ------------------------------------------------------------------

    /** All registrations of a user, newest event first, with event and venue info. */
    public static function findByUser(int $userId): array
    {
        $stmt = db()->prepare(
            'SELECT r.id, r.status, r.registered_at, r.event_id,
                    e.title, e.event_date, e.event_time,
                    v.name AS venue_name,
                    (TIMESTAMP(e.event_date, e.event_time) <= NOW()) AS is_past
             FROM registrations r
             JOIN events e ON e.id = r.event_id
             JOIN venues v ON v.id = e.venue_id
             WHERE r.user_id = ?
             ORDER BY e.event_date DESC, e.event_time DESC, r.id DESC'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /** The registration of this user for this event, or null. */
    public static function findByUserAndEvent(int $userId, int $eventId): ?array
    {
        $stmt = db()->prepare(
            'SELECT ' . self::COLUMNS . ' FROM registrations WHERE user_id = ? AND event_id = ?'
        );
        $stmt->execute([$userId, $eventId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Registrations of an event, with the participant's name and e-mail, for the organizer's page.
     * Actionable rows come first (pending, confirmed, waitlisted, cancelled, rejected), then
     * chronological order. Waitlisted rows are in queue order and carry waitlist_position
     * (1 = next), computed from that order.
     */
    public static function findByEvent(int $eventId): array
    {
        $stmt = db()->prepare(
            "SELECT r.id, r.user_id, r.status, r.registered_at,
                    u.name AS user_name, u.email AS user_email
             FROM registrations r
             JOIN users u ON u.id = r.user_id
             WHERE r.event_id = ?
             ORDER BY FIELD(r.status, 'pending', 'confirmed', 'waitlisted', 'cancelled', 'rejected'),
                      r.registered_at, r.id"
        );
        $stmt->execute([$eventId]);

        $rows = $stmt->fetchAll();
        $position = 0;
        foreach ($rows as $index => $row) {
            if ($row['status'] === 'waitlisted') {
                $position++;
                $rows[$index]['waitlist_position'] = $position;
            } else {
                $rows[$index]['waitlist_position'] = null;
            }
        }
        return $rows;
    }

    public static function findById(int $id): ?array
    {
        $stmt = db()->prepare('SELECT ' . self::COLUMNS . ' FROM registrations WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function countConfirmed(int $eventId): int
    {
        $stmt = db()->prepare(
            "SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status = 'confirmed'"
        );
        $stmt->execute([$eventId]);
        return (int)$stmt->fetchColumn();
    }

    /** Seats taken = pending + confirmed. */
    public static function seatsTaken(int $eventId): int
    {
        $stmt = db()->prepare(
            "SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status IN ('pending', 'confirmed')"
        );
        $stmt->execute([$eventId]);
        return (int)$stmt->fetchColumn();
    }

    /** Number of people waiting for a seat. */
    public static function waitlistCount(int $eventId): int
    {
        $stmt = db()->prepare(
            "SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status = 'waitlisted'"
        );
        $stmt->execute([$eventId]);
        return (int)$stmt->fetchColumn();
    }

    /** Position of a waitlisted registration (1 = next in line), or null if it is not waitlisted. */
    public static function waitlistPosition(int $registrationId): ?int
    {
        $reg = self::findById($registrationId);
        if ($reg === null || $reg['status'] !== 'waitlisted') {
            return null;
        }
        return self::countOlderWaitlisted(
            (int)$reg['event_id'],
            (string)$reg['registered_at'],
            $registrationId
        ) + 1;
    }

    /**
     * Positions of a user's waitlisted registrations: [registration_id => position],
     * computed in ONE query (no query per row).
     */
    public static function waitlistPositionsForUser(int $userId): array
    {
        $stmt = db()->prepare(
            "SELECT r.id, COUNT(w.id) + 1 AS position
             FROM registrations r
             LEFT JOIN registrations w
               ON w.event_id = r.event_id
              AND w.status = 'waitlisted'
              AND (w.registered_at < r.registered_at
                   OR (w.registered_at = r.registered_at AND w.id < r.id))
             WHERE r.user_id = ? AND r.status = 'waitlisted'
             GROUP BY r.id"
        );
        $stmt->execute([$userId]);
        $positions = [];
        foreach ($stmt->fetchAll() as $row) {
            $positions[(int)$row['id']] = (int)$row['position'];
        }
        return $positions;
    }

    /** How many waitlisted rows are strictly older than this (registered_at, id) pair. */
    private static function countOlderWaitlisted(int $eventId, string $registeredAt, int $registrationId): int
    {
        $stmt = db()->prepare(
            "SELECT COUNT(*) FROM registrations
             WHERE event_id = ? AND status = 'waitlisted'
               AND (registered_at < ? OR (registered_at = ? AND id < ?))"
        );
        $stmt->execute([$eventId, $registeredAt, $registeredAt, $registrationId]);
        return (int)$stmt->fetchColumn();
    }

    /** True once the event date + time have passed (also true if the event does not exist). */
    public static function eventIsPast(int $eventId): bool
    {
        $stmt = db()->prepare(
            'SELECT (TIMESTAMP(event_date, event_time) <= NOW()) FROM events WHERE id = ?'
        );
        $stmt->execute([$eventId]);
        $value = $stmt->fetchColumn();
        return $value === false ? true : (int)$value === 1;
    }

    // ------------------------------------------------------------------
    // Actions. Each returns ['ok' => bool, 'code' => int, 'message' => string, 'event_id' => ?int]
    // ------------------------------------------------------------------

    /**
     * Registers a user to an event.
     * Rules: the event exists and is not past; a user has ONE row per event (UNIQUE);
     * a cancelled registration is reused; a rejected one cannot be redone by the user.
     * No queue jumping: 'pending' only when a seat is free AND nobody is waitlisted,
     * otherwise the registration is 'waitlisted'.
     */
    public static function register(int $userId, int $eventId): array
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            // Lock the event row: two people cannot take the last seat at the same time.
            $stmt = $pdo->prepare(
                'SELECT max_capacity, (TIMESTAMP(event_date, event_time) <= NOW()) AS is_past
                 FROM events WHERE id = ? FOR UPDATE'
            );
            $stmt->execute([$eventId]);
            $event = $stmt->fetch();
            if ($event === false) {
                return self::abort($pdo, 404, "Cet événement n'existe pas.");
            }
            if ((int)$event['is_past'] === 1) {
                return self::abort($pdo, 409, 'Cet événement est passé : les inscriptions sont fermées.', $eventId);
            }

            $stmt = $pdo->prepare(
                'SELECT id, status FROM registrations WHERE user_id = ? AND event_id = ? FOR UPDATE'
            );
            $stmt->execute([$userId, $eventId]);
            $existing = $stmt->fetch();

            if ($existing !== false && $existing['status'] === 'rejected') {
                return self::abort($pdo, 409, "Votre inscription a été refusée par l'organisateur.", $eventId);
            }
            if ($existing !== false && $existing['status'] !== 'cancelled') {
                return self::abort($pdo, 409, 'Vous êtes déjà inscrit à cet événement.', $eventId);
            }

            // No queue jumping: a free seat is not enough while someone is already waiting.
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status IN ('pending', 'confirmed')"
            );
            $stmt->execute([$eventId]);
            $taken = (int)$stmt->fetchColumn();

            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status = 'waitlisted'"
            );
            $stmt->execute([$eventId]);
            $waiting = (int)$stmt->fetchColumn();

            $status = ($taken < (int)$event['max_capacity'] && $waiting === 0) ? 'pending' : 'waitlisted';

            if ($existing !== false) {
                // cancelled before: reuse the row (UNIQUE user_id + event_id), back of the line
                $stmt = $pdo->prepare(
                    'UPDATE registrations SET status = ?, registered_at = NOW() WHERE id = ?'
                );
                $stmt->execute([$status, (int)$existing['id']]);
                $registrationId = (int)$existing['id'];
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO registrations (user_id, event_id, status) VALUES (?, ?, ?)'
                );
                $stmt->execute([$userId, $eventId, $status]);
                $registrationId = (int)$pdo->lastInsertId();
            }

            $message = $status === 'pending'
                ? "Inscription enregistrée : elle sera confirmée par l'organisateur."
                : "Cet événement est complet : vous êtes sur la liste d'attente (position "
                    . self::waitlistPosition($registrationId) . ').';

            $pdo->commit();
            return self::ok($message, $eventId);
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (($ex->errorInfo[1] ?? 0) === 1062) {      // duplicate (user_id, event_id)
                return self::fail(409, 'Vous êtes déjà inscrit à cet événement.', $eventId);
            }
            throw $ex;
        }
    }

    /**
     * Promotes waitlisted registrations to 'pending' (keeping their registered_at) as long as
     * a seat is free and someone is waiting. Returns the promoted ids, in promotion order.
     * Works inside the caller's transaction (cancel, reject, capacity increase) or standalone:
     * it then opens its own transaction. Either way the EVENT row is locked first.
     */
    public static function promoteNext(int $eventId): array
    {
        $pdo = db();
        $ownTransaction = !$pdo->inTransaction();
        if ($ownTransaction) {
            $pdo->beginTransaction();
        }

        $promoted = [];
        try {
            // Lock order: the event row first, then the registration rows.
            $stmt = $pdo->prepare('SELECT max_capacity FROM events WHERE id = ? FOR UPDATE');
            $stmt->execute([$eventId]);
            $event = $stmt->fetch();
            if ($event === false) {
                if ($ownTransaction) {
                    $pdo->commit();
                }
                return [];
            }

            while (true) {
                $stmt = $pdo->prepare(
                    "SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status IN ('pending', 'confirmed')"
                );
                $stmt->execute([$eventId]);
                if ((int)$stmt->fetchColumn() >= (int)$event['max_capacity']) {
                    break;
                }

                $stmt = $pdo->prepare(
                    "SELECT id FROM registrations WHERE event_id = ? AND status = 'waitlisted'
                     ORDER BY registered_at, id LIMIT 1 FOR UPDATE"
                );
                $stmt->execute([$eventId]);
                $next = $stmt->fetchColumn();
                if ($next === false) {
                    break;
                }

                $stmt = $pdo->prepare("UPDATE registrations SET status = 'pending' WHERE id = ?");
                $stmt->execute([(int)$next]);
                $promoted[] = (int)$next;
            }

            if ($ownTransaction) {
                $pdo->commit();
            }
            return $promoted;
        } catch (PDOException $ex) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }

    /**
     * Cancels a registration. Only the OWNER can cancel, only while it is pending, confirmed
     * or waitlisted, and not once the event has passed (attendance and statistics depend on it).
     * Cancelling a pending or confirmed registration frees a seat and promotes the next waiter;
     * cancelling a waitlisted one promotes nobody.
     */
    public static function cancel(int $userId, int $registrationId): array
    {
        $reg = self::findById($registrationId);
        if ($reg === null) {
            return self::fail(404, 'Inscription introuvable.');
        }
        $eventId = (int)$reg['event_id'];
        if ((int)$reg['user_id'] !== $userId) {
            return self::fail(403, 'Vous ne pouvez annuler que votre propre inscription.', $eventId);
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            // same lock order as register(): event first, then the registration
            $stmt = $pdo->prepare(
                'SELECT (TIMESTAMP(event_date, event_time) <= NOW()) AS is_past
                 FROM events WHERE id = ? FOR UPDATE'
            );
            $stmt->execute([$eventId]);
            $event = $stmt->fetch();

            $stmt = $pdo->prepare('SELECT user_id, status FROM registrations WHERE id = ? FOR UPDATE');
            $stmt->execute([$registrationId]);
            $locked = $stmt->fetch();

            if ($event === false || $locked === false || (int)$locked['user_id'] !== $userId) {
                return self::abort($pdo, 404, 'Inscription introuvable.');
            }
            if (!in_array($locked['status'], self::CANCELLABLE, true)) {
                return self::abort($pdo, 409, 'Cette inscription ne peut plus être annulée.', $eventId);
            }
            if ((int)$event['is_past'] === 1) {
                return self::abort($pdo, 409, "L'événement est passé : l'annulation n'est plus possible.", $eventId);
            }

            $stmt = $pdo->prepare("UPDATE registrations SET status = 'cancelled' WHERE id = ?");
            $stmt->execute([$registrationId]);

            // A freed seat goes to the oldest waiter (never when a waiter leaves the queue).
            if (in_array($locked['status'], ['pending', 'confirmed'], true)) {
                self::promoteNext($eventId);
            }

            $pdo->commit();
            return self::ok('Votre inscription a été annulée.', $eventId);
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }

    /**
     * Confirms a pending registration (organizer/admin action). Refused for past events
     * and for any status other than 'pending'. Locks the event row first.
     */
    public static function confirm(int $registrationId): array
    {
        $reg = self::findById($registrationId);
        if ($reg === null) {
            return self::fail(404, 'Inscription introuvable.');
        }
        $eventId = (int)$reg['event_id'];

        $pdo = db();
        $ownTransaction = !$pdo->inTransaction();
        if ($ownTransaction) {
            $pdo->beginTransaction();
        }
        try {
            // same lock order everywhere: event first, then the registration
            $stmt = $pdo->prepare(
                'SELECT (TIMESTAMP(event_date, event_time) <= NOW()) AS is_past
                 FROM events WHERE id = ? FOR UPDATE'
            );
            $stmt->execute([$eventId]);
            $event = $stmt->fetch();

            $stmt = $pdo->prepare('SELECT status FROM registrations WHERE id = ? FOR UPDATE');
            $stmt->execute([$registrationId]);
            $locked = $stmt->fetch();

            if ($event === false || $locked === false) {
                return self::abortOwn($pdo, $ownTransaction, 404, 'Inscription introuvable.');
            }
            if ((int)$event['is_past'] === 1) {
                return self::abortOwn($pdo, $ownTransaction, 409, "L'événement est passé : la validation n'est plus possible.", $eventId);
            }
            if ($locked['status'] !== 'pending') {
                return self::abortOwn($pdo, $ownTransaction, 409, 'Seule une inscription en attente peut être confirmée.', $eventId);
            }

            $stmt = $pdo->prepare("UPDATE registrations SET status = 'confirmed' WHERE id = ?");
            $stmt->execute([$registrationId]);

            if ($ownTransaction) {
                $pdo->commit();
            }
            return self::ok('Inscription confirmée.', $eventId);
        } catch (PDOException $ex) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }

    /**
     * Rejects a pending, confirmed or waitlisted registration (organizer/admin action).
     * Refused for past events and for cancelled/rejected rows. A freed seat (pending or
     * confirmed) immediately goes to the oldest waiter, inside the same transaction.
     */
    public static function reject(int $registrationId): array
    {
        $reg = self::findById($registrationId);
        if ($reg === null) {
            return self::fail(404, 'Inscription introuvable.');
        }
        $eventId = (int)$reg['event_id'];

        $pdo = db();
        $ownTransaction = !$pdo->inTransaction();
        if ($ownTransaction) {
            $pdo->beginTransaction();
        }
        try {
            // same lock order everywhere: event first, then the registration
            $stmt = $pdo->prepare(
                'SELECT (TIMESTAMP(event_date, event_time) <= NOW()) AS is_past
                 FROM events WHERE id = ? FOR UPDATE'
            );
            $stmt->execute([$eventId]);
            $event = $stmt->fetch();

            $stmt = $pdo->prepare('SELECT status FROM registrations WHERE id = ? FOR UPDATE');
            $stmt->execute([$registrationId]);
            $locked = $stmt->fetch();

            if ($event === false || $locked === false) {
                return self::abortOwn($pdo, $ownTransaction, 404, 'Inscription introuvable.');
            }
            if ((int)$event['is_past'] === 1) {
                return self::abortOwn($pdo, $ownTransaction, 409, "L'événement est passé : la validation n'est plus possible.", $eventId);
            }
            if (!in_array($locked['status'], ['pending', 'confirmed', 'waitlisted'], true)) {
                return self::abortOwn($pdo, $ownTransaction, 409, 'Cette inscription ne peut pas être refusée.', $eventId);
            }

            $stmt = $pdo->prepare("UPDATE registrations SET status = 'rejected' WHERE id = ?");
            $stmt->execute([$registrationId]);

            // A rejected waiter frees no seat; a rejected pending/confirmed one does.
            if (in_array($locked['status'], ['pending', 'confirmed'], true)) {
                self::promoteNext($eventId);
            }

            if ($ownTransaction) {
                $pdo->commit();
            }
            return self::ok('Inscription refusée.', $eventId);
        } catch (PDOException $ex) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }

    // ------------------------------------------------------------------
    // Result helpers
    // ------------------------------------------------------------------

    private static function ok(string $message, int $eventId): array
    {
        return ['ok' => true, 'code' => 200, 'message' => $message, 'event_id' => $eventId];
    }

    private static function fail(int $code, string $message, ?int $eventId = null): array
    {
        return ['ok' => false, 'code' => $code, 'message' => $message, 'event_id' => $eventId];
    }

    /** Rolls the open transaction back and returns a failure. */
    private static function abort(PDO $pdo, int $code, string $message, ?int $eventId = null): array
    {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return self::fail($code, $message, $eventId);
    }

    /**
     * Same as abort(), but only rolls back when this call opened the transaction:
     * a caller's transaction must survive a refused confirm()/reject().
     */
    private static function abortOwn(PDO $pdo, bool $ownTransaction, int $code, string $message, ?int $eventId = null): array
    {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return self::fail($code, $message, $eventId);
    }
}
