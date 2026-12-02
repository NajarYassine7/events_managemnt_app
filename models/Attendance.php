<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/Registration.php';

/**
 * Attendance model: all SQL for the `attendance` table lives here.
 * One row per registration, only for confirmed ones (checked here, not in SQL).
 * present: 1 = présent, 0 = absent, no row (null) = pas encore marqué.
 */
class Attendance
{
    /** Event header for the attendance list / PDF (null if the event does not exist). */
    public static function eventInfo(int $eventId): ?array
    {
        $stmt = db()->prepare(
            'SELECT e.id, e.title, e.event_date, e.event_time, v.name AS venue_name
             FROM events e
             JOIN venues v ON v.id = e.venue_id
             WHERE e.id = ?'
        );
        $stmt->execute([$eventId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** Confirmed participants of an event with their attendance (present = null if not marked). */
    public static function findByEvent(int $eventId): array
    {
        $stmt = db()->prepare(
            "SELECT r.id AS registration_id, r.user_id,
                    u.name AS user_name, u.email AS user_email,
                    a.present, a.marked_at, a.marked_by
             FROM registrations r
             JOIN users u ON u.id = r.user_id
             LEFT JOIN attendance a ON a.registration_id = r.id
             WHERE r.event_id = ? AND r.status = 'confirmed'
             ORDER BY u.name, r.id"
        );
        $stmt->execute([$eventId]);

        $rows = $stmt->fetchAll();
        foreach ($rows as $i => $row) {
            $rows[$i]['present'] = $row['present'] === null ? null : (int)$row['present'];
        }
        return $rows;
    }

    /** Participation history of a user (confirmed registrations), most recent event first. */
    public static function historyByUser(int $userId): array
    {
        $stmt = db()->prepare(
            "SELECT r.id AS registration_id, e.id AS event_id, e.title, e.event_date, e.event_time,
                    v.name AS venue_name, a.present, a.marked_at,
                    (TIMESTAMP(e.event_date, e.event_time) <= NOW()) AS is_past
             FROM registrations r
             JOIN events e ON e.id = r.event_id
             JOIN venues v ON v.id = e.venue_id
             LEFT JOIN attendance a ON a.registration_id = r.id
             WHERE r.user_id = ? AND r.status = 'confirmed'
             ORDER BY e.event_date DESC, e.event_time DESC, r.id DESC"
        );
        $stmt->execute([$userId]);

        $rows = $stmt->fetchAll();
        foreach ($rows as $i => $row) {
            $rows[$i]['present'] = $row['present'] === null ? null : (int)$row['present'];
            $rows[$i]['is_past'] = (int)$row['is_past'] === 1;
        }
        return $rows;
    }

    /**
     * Marks a confirmed registration present (true) or absent (false); can be redone.
     * Refused if the registration is not confirmed or the event has not started yet.
     * Locks the EVENT row first, then the registration (same order as Registration).
     */
    public static function mark(int $registrationId, bool $present, ?int $markedBy = null): array
    {
        $reg = Registration::findById($registrationId);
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
            if ($locked['status'] !== 'confirmed') {
                return self::abortOwn($pdo, $ownTransaction, 409,
                    'La présence ne peut être enregistrée que pour une inscription confirmée.', $eventId);
            }
            if ((int)$event['is_past'] !== 1) {
                return self::abortOwn($pdo, $ownTransaction, 409,
                    "L'événement n'a pas encore commencé : la présence ne peut pas être enregistrée.", $eventId);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO attendance (registration_id, present, marked_by, marked_at)
                 VALUES (?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE present = VALUES(present),
                                         marked_by = VALUES(marked_by),
                                         marked_at = NOW()'
            );
            $stmt->execute([$registrationId, $present ? 1 : 0, $markedBy]);

            if ($ownTransaction) {
                $pdo->commit();
            }
            return self::ok($present ? 'Présence enregistrée.' : 'Absence enregistrée.', $eventId);
        } catch (PDOException $ex) {
            if ($ownTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }

    // ---- result helpers (same shape as Registration) ----

    private static function ok(string $message, int $eventId): array
    {
        return ['ok' => true, 'code' => 200, 'message' => $message, 'event_id' => $eventId];
    }

    private static function fail(int $code, string $message, ?int $eventId = null): array
    {
        return ['ok' => false, 'code' => $code, 'message' => $message, 'event_id' => $eventId];
    }

    /** Rolls back only if this call opened the transaction. */
    private static function abortOwn(PDO $pdo, bool $ownTransaction, int $code, string $message, ?int $eventId = null): array
    {
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return self::fail($code, $message, $eventId);
    }
}