<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/Venue.php';

/** Event model: all SQL for the `events` table lives here. */
class Event
{
    /** Liste des événements (page events.php), avec le nom du lieu. */
    public static function findAll(): array
    {
        return db()->query(
            'SELECT e.id, e.title, e.event_date, e.event_time, e.max_capacity,
                    e.cover_image, v.name AS venue_name
             FROM events e
             JOIN venues v ON v.id = e.venue_id
             ORDER BY e.event_date, e.event_time'
        )->fetchAll();
    }

    /** Un événement avec lieu et organisateur, ou null s'il n'existe pas. */
    public static function findById(int $id): ?array
    {
        $stmt = db()->prepare(
            'SELECT e.*, v.name AS venue_name, v.address AS venue_address,
                    u.name AS organizer_name
             FROM events e
             JOIN venues v ON v.id = e.venue_id
             JOIN users u  ON u.id = e.organizer_id
             WHERE e.id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** Le lieu est-il déjà pris à cette date et cette heure ? */
    public static function existsAt(int $venueId, string $date, string $time, ?int $excludeEventId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM events WHERE venue_id = ? AND event_date = ? AND event_time = ?';
        $params = [$venueId, $date, $time];

        if ($excludeEventId !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeEventId;
        }

        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn() > 0;
    }

    /**
     * Valide les données du formulaire (règles du diagramme de séquence).
     * Retourne [] si tout est bon, sinon ['champ' => 'message'].
     */
    public static function validate(array $data, ?int $excludeEventId = null): array
    {
        $errors = [];

        $title = trim((string)($data['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 150) {
            $errors['title'] = 'Le titre est obligatoire (150 caractères maximum).';
        }

        $description = trim((string)($data['description'] ?? ''));
        if (mb_strlen($description) > 2000) {
            $errors['description'] = 'La description est trop longue (2000 caractères maximum).';
        }

        $date = (string)($data['event_date'] ?? '');
        $d = DateTime::createFromFormat('Y-m-d', $date);
        if ($d === false || $d->format('Y-m-d') !== $date) {
            $errors['event_date'] = 'La date est invalide.';
        } elseif ($date < date('Y-m-d')) {
            $errors['event_date'] = 'La date doit être dans le futur.';
        }

        $time = (string)($data['event_time'] ?? '');
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            $errors['event_time'] = "L'heure est invalide.";
        }

        $capacity = filter_var($data['max_capacity'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($capacity === false) {
            $errors['max_capacity'] = 'Capacité minimale : 1.';
        } elseif ($excludeEventId !== null) {
            // editing: never go below the seats already taken (pending + confirmed)
            $stmt = db()->prepare(
                "SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status IN ('pending', 'confirmed')"
            );
            $stmt->execute([$excludeEventId]);
            $taken = (int)$stmt->fetchColumn();
            if ($capacity < $taken) {
                $errors['max_capacity'] = 'Capacité inférieure aux places déjà réservées (' . $taken . ').';
            }
        }

        $venueId = filter_var($data['venue_id'] ?? null, FILTER_VALIDATE_INT);
        $venue = $venueId === false ? null : Venue::findById($venueId);
        if ($venue === null) {
            $errors['venue_id'] = "Le lieu n'existe pas.";
        } else {
            if ($capacity !== false && !isset($errors['max_capacity']) && $capacity > (int)$venue['capacity']) {
                $errors['max_capacity'] = 'La capacité dépasse celle du lieu ('
                    . (int)$venue['capacity'] . ' places).';
            }
            if (!isset($errors['event_date']) && !isset($errors['event_time'])
                && self::existsAt($venueId, $date, $time, $excludeEventId)) {
                $errors['venue_id'] = 'Lieu déjà réservé à cette date et heure.';
            }
        }
        return $errors;
    }

    /** Vérifie si l'utilisateur peut modifier ou supprimer cet événement. */
    public static function canManage(array $event, ?array $user): bool
    {
        if ($user === null) {
            return false;
        }
        return $user['role'] === 'admin'
            || ($user['role'] === 'organizer' && (int)$event['organizer_id'] === (int)$user['id']);
    }

    /** Liste filtrée des événements (ex. ['organizer_id' => 3]), avec le nom du lieu. */
       /**
     * Construit la clause WHERE à partir des filtres.
     * Filtres acceptés (tous facultatifs) :
     *   q (mot-clé), from / to (dates AAAA-MM-JJ), venue_id, organizer_id,
     *   when ('upcoming' = à venir, 'past' = passés).
     * Retourne [texte SQL, liste des valeurs]. Les valeurs passent TOUJOURS par des « ? ».
     */
    private static function buildWhere(array $filters): array
    {
        $where = [];
        $params = [];

        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(e.title LIKE ? OR e.description LIKE ?)';
            $params[] = '%' . $q . '%';
            $params[] = '%' . $q . '%';
        }

        foreach (['from' => '>=', 'to' => '<='] as $key => $operator) {
            $value = (string)($filters[$key] ?? '');
            $d = DateTime::createFromFormat('Y-m-d', $value);
            if ($d !== false && $d->format('Y-m-d') === $value) {
                $where[] = 'e.event_date ' . $operator . ' ?';
                $params[] = $value;
            }
        }

        $venueId = filter_var($filters['venue_id'] ?? null, FILTER_VALIDATE_INT);
        if ($venueId !== false) {
            $where[] = 'e.venue_id = ?';
            $params[] = $venueId;
        }

        $organizerId = filter_var($filters['organizer_id'] ?? null, FILTER_VALIDATE_INT);
        if ($organizerId !== false) {
            $where[] = 'e.organizer_id = ?';
            $params[] = $organizerId;
        }

        $when = $filters['when'] ?? '';
        if ($when === 'upcoming') {
            $where[] = 'TIMESTAMP(e.event_date, e.event_time) >= NOW()';
        } elseif ($when === 'past') {
            $where[] = 'TIMESTAMP(e.event_date, e.event_time) < NOW()';
        }

        $sql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        return [$sql, $params];
    }

    /**
     * Liste filtrée des événements, avec le nom du lieu.
     * $limit et $offset servent à la pagination (null = pas de limite).
     */
    public static function search(array $filters = [], ?int $limit = null, int $offset = 0): array
    {
        [$whereSql, $params] = self::buildWhere($filters);

        // Les événements passés s'affichent du plus récent au plus ancien.
        $order = ($filters['when'] ?? '') === 'past'
            ? 'e.event_date DESC, e.event_time DESC'
            : 'e.event_date, e.event_time';

        $sql = 'SELECT e.id, e.title, e.event_date, e.event_time, e.max_capacity,
                       e.organizer_id, e.cover_image, v.name AS venue_name
                FROM events e
                JOIN venues v ON v.id = e.venue_id'
             . $whereSql
             . ' ORDER BY ' . $order;

        if ($limit !== null) {
            $sql .= ' LIMIT ? OFFSET ?';
        }

        $stmt = db()->prepare($sql);
        $i = 1;
        foreach ($params as $value) {
            $stmt->bindValue($i++, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        if ($limit !== null) {
            $stmt->bindValue($i++, $limit, PDO::PARAM_INT);
            $stmt->bindValue($i, $offset, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** Nombre total d'événements qui correspondent aux filtres (pour la pagination). */
    public static function countSearch(array $filters = []): int
    {
        [$whereSql, $params] = self::buildWhere($filters);

        $stmt = db()->prepare('SELECT COUNT(*) FROM events e' . $whereSql);
        $i = 1;
        foreach ($params as $value) {
            $stmt->bindValue($i++, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->execute();
        return (int)$stmt->fetchColumn();
    }
        /**
     * Liste des événements avec leurs compteurs d'inscriptions, en UNE seule requête.
     * Mêmes filtres que search() (ex. ['organizer_id' => 3]).
     * Colonnes ajoutées :
     *   seats_taken      = inscriptions pending + confirmed (places occupées)
     *   pending_count    = inscriptions à valider (pending)
     *   waitlisted_count = personnes en liste d'attente (waitlisted)
     */
    public static function searchWithCounts(array $filters = []): array
    {
        [$whereSql, $params] = self::buildWhere($filters);

        $sql = "SELECT e.id, e.title, e.event_date, e.event_time, e.max_capacity,
                       e.organizer_id, e.cover_image, v.name AS venue_name,
                       COUNT(CASE WHEN r.status IN ('pending', 'confirmed') THEN 1 END) AS seats_taken,
                       COUNT(CASE WHEN r.status = 'pending' THEN 1 END)                 AS pending_count,
                       COUNT(CASE WHEN r.status = 'waitlisted' THEN 1 END)              AS waitlisted_count,
                    COUNT(r.id)                                                      AS registrations_total
                       
                FROM events e
                JOIN venues v ON v.id = e.venue_id
                LEFT JOIN registrations r ON r.event_id = e.id"
             . $whereSql
             . ' GROUP BY e.id, e.title, e.event_date, e.event_time, e.max_capacity,
                          e.organizer_id, e.cover_image, v.name
                ORDER BY e.event_date, e.event_time';

        $stmt = db()->prepare($sql);
        $i = 1;
        foreach ($params as $value) {
            $stmt->bindValue($i++, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** Insère un événement et retourne son id. Appelez validate() avant. */
    public static function create(array $data, int $organizerId): int
    {
        $description = trim((string)($data['description'] ?? ''));
        $stmt = db()->prepare(
            'INSERT INTO events
               (title, description, cover_image, event_date, event_time, venue_id, max_capacity, organizer_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            trim((string)$data['title']),
            $description === '' ? null : $description,
            isset($data['cover_image']) && $data['cover_image'] !== '' ? (string)$data['cover_image'] : null,
            (string)$data['event_date'],
            (string)$data['event_time'],
            (int)$data['venue_id'],
            (int)$data['max_capacity'],
            $organizerId,
        ]);
        return (int)db()->lastInsertId();
    }

    /** Met à jour un événement existant. Appelez validate() avant. */
    public static function update(int $id, array $data): void
    {
        $description = trim((string)($data['description'] ?? ''));
        $stmt = db()->prepare(
            'UPDATE events
             SET title = ?, description = ?, event_date = ?, event_time = ?,
                 venue_id = ?, max_capacity = ?
             WHERE id = ?'
        );
        $stmt->execute([
            trim((string)$data['title']),
            $description === '' ? null : $description,
            (string)$data['event_date'],
            (string)$data['event_time'],
            (int)$data['venue_id'],
            (int)$data['max_capacity'],
            $id,
        ]);
    }

    /** Remplace le chemin de la photo de couverture (null = aucune). */
    public static function setCoverImage(int $id, ?string $path): void
    {
        $stmt = db()->prepare('UPDATE events SET cover_image = ? WHERE id = ?');
        $stmt->execute([$path, $id]);
    }

    /** Supprime un événement par son id. */
    public static function delete(int $id): void
    {
        $stmt = db()->prepare('DELETE FROM events WHERE id = ?');
        $stmt->execute([$id]);
    }
        /** Nombre d'inscriptions (tous statuts) qui seront supprimées avec l'événement. */
    public static function registrationCount(int $eventId): int
    {
        $stmt = db()->prepare('SELECT COUNT(*) FROM registrations WHERE event_id = ?');
        $stmt->execute([$eventId]);
        return (int)$stmt->fetchColumn();
    }

    /** Prochains événements (page d'accueil), avec le nom du lieu. */
    public static function upcoming(int $limit = 3): array
    {
        $stmt = db()->prepare(
            'SELECT e.id, e.title, e.description, e.cover_image, e.event_date, e.event_time,
                    e.max_capacity, v.name AS venue_name
         FROM events e
         JOIN venues v ON v.id = e.venue_id
         WHERE TIMESTAMP(e.event_date, e.event_time) >= NOW()
         ORDER BY e.event_date, e.event_time
         LIMIT ?'
        );
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
