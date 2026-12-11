<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';

/**
 * Stats model: statistiques sur les événements et les inscriptions (lecture seule).
 * Pas d'interface pour l'instant. Requêtes préparées uniquement.
 *
 * "Passé" est décidé par MySQL (NOW()), comme dans Registration.php.
 * Les taux sont des pourcentages arrondis à 2 décimales.
 */
class Stats
{
    private const STATUSES = ['pending', 'confirmed', 'waitlisted', 'cancelled', 'rejected'];

    /** Nombre d'événements : ['total' => int, 'upcoming' => int, 'past' => int]. */
    public static function countEvents(): array
    {
        $stmt = db()->prepare(
            'SELECT COUNT(*) AS total,
                    COALESCE(SUM(TIMESTAMP(event_date, event_time) >  NOW()), 0) AS upcoming,
                    COALESCE(SUM(TIMESTAMP(event_date, event_time) <= NOW()), 0) AS past
             FROM events'
        );
        $stmt->execute();
        $row = $stmt->fetch();

        return [
            'total'    => (int)$row['total'],
            'upcoming' => (int)$row['upcoming'],
            'past'     => (int)$row['past'],
        ];
    }

    /**
     * Inscriptions par événement et par statut (tous les statuts présents, 0 si aucune).
     * Retourne [event_id => ['title' => string, 'statuses' => [status => int], 'total' => int]].
     */
    public static function registrationsByEvent(): array
    {
        $stmt = db()->prepare(
            'SELECT e.id, e.title, r.status, COUNT(r.id) AS nb
             FROM events e
             LEFT JOIN registrations r ON r.event_id = e.id
             GROUP BY e.id, e.title, e.event_date, e.event_time, r.status
             ORDER BY e.event_date, e.event_time, e.id'
        );
        $stmt->execute();

        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $id = (int)$row['id'];
            if (!isset($result[$id])) {
                $result[$id] = [
                    'title'    => $row['title'],
                    'statuses' => array_fill_keys(self::STATUSES, 0),
                    'total'    => 0,
                ];
            }
            if ($row['status'] !== null) {   // NULL = événement sans inscription
                $result[$id]['statuses'][$row['status']] = (int)$row['nb'];
                $result[$id]['total'] += (int)$row['nb'];
            }
        }
        return $result;
    }

    /**
     * Taux de remplissage par événement = confirmées / max_capacity * 100.
     * Retourne une liste de ['event_id', 'title', 'confirmed', 'max_capacity', 'rate'].
     */
    public static function fillRates(): array
    {
        $stmt = db()->prepare(
            "SELECT e.id, e.title, e.max_capacity, COUNT(r.id) AS confirmed
             FROM events e
             LEFT JOIN registrations r ON r.event_id = e.id AND r.status = 'confirmed'
             GROUP BY e.id, e.title, e.max_capacity, e.event_date, e.event_time
             ORDER BY e.event_date, e.event_time, e.id"
        );
        $stmt->execute();

        $rates = [];
        foreach ($stmt->fetchAll() as $row) {
            $confirmed = (int)$row['confirmed'];
            $max       = (int)$row['max_capacity'];   // > 0 garanti par le CHECK du schéma
            $rates[] = [
                'event_id'     => (int)$row['id'],
                'title'        => $row['title'],
                'confirmed'    => $confirmed,
                'max_capacity' => $max,
                'rate'         => $max > 0 ? round($confirmed / $max * 100, 2) : 0.0,   // jamais de division par zéro
            ];
        }
        return $rates;
    }

    /**
     * Top des événements par nombre d'inscriptions actives (pending + confirmed + waitlisted).
     * Les annulées et refusées ne comptent pas. Égalité : l'id le plus petit d'abord.
     * Retourne une liste de ['event_id', 'title', 'total'].
     */
    public static function topEvents(int $limit = 5): array
    {
        $stmt = db()->prepare(
            "SELECT e.id, e.title, COUNT(r.id) AS total
             FROM events e
             LEFT JOIN registrations r ON r.event_id = e.id
                  AND r.status IN ('pending', 'confirmed', 'waitlisted')
             GROUP BY e.id, e.title
             ORDER BY total DESC, e.id ASC
             LIMIT ?"
        );
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();

        $top = [];
        foreach ($stmt->fetchAll() as $row) {
            $top[] = [
                'event_id' => (int)$row['id'],
                'title'    => $row['title'],
                'total'    => (int)$row['total'],
            ];
        }
        return $top;
    }

    /**
     * Taux de présence d'un événement = présents / confirmés * 100.
     * Retourne null s'il n'y a aucune inscription confirmée (division impossible).
     */
    public static function attendanceRate(int $eventId): ?float
    {
        $stmt = db()->prepare(
            "SELECT COUNT(r.id) AS confirmed, COALESCE(SUM(a.present), 0) AS present
             FROM registrations r
             LEFT JOIN attendance a ON a.registration_id = r.id
             WHERE r.event_id = ? AND r.status = 'confirmed'"
        );
        $stmt->execute([$eventId]);
        $row = $stmt->fetch();

        $confirmed = (int)$row['confirmed'];
        if ($confirmed === 0) {
            return null;
        }
        return round((int)$row['present'] / $confirmed * 100, 2);
    }
     
    public static function registrationsByMonth(): array
    {
        $stmt = db()->prepare(
            "SELECT DATE_FORMAT(registered_at, '%Y-%m') AS month, COUNT(*) AS total
             FROM registrations
             GROUP BY month
             ORDER BY month"
        );
        $stmt->execute();

        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [
                'month' => $row['month'],
                'total' => (int)$row['total'],
            ];
        }
        return $rows;
    }
}