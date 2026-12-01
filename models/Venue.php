<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';

/**
 * Venue model: all SQL for the `venues` table lives here.
 * Controllers validate with Venue::validate(), then call create().
 */
class Venue
{
    private const COLUMNS = 'id, name, address, capacity, description';

    /** All venues, sorted by name. Also used by B to fill the venue dropdown. */
    public static function findAll(): array
    {
        return db()
            ->query('SELECT ' . self::COLUMNS . ' FROM venues ORDER BY name')
            ->fetchAll();
    }

    /** One venue, or null if the id does not exist. */
    public static function findById(int $id): ?array
    {
        $stmt = db()->prepare('SELECT ' . self::COLUMNS . ' FROM venues WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Validates raw form data. Returns [] when valid,
     * otherwise ['field' => 'message (in French)'].
     * When editing ($venueId not null), the capacity may not drop below the
     * biggest max_capacity of the events already booked in this venue.
     */
    public static function validate(array $data, ?int $venueId = null): array
    {
        $errors = [];

        $name = trim((string)($data['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 150) {
            $errors['name'] = 'Le nom est obligatoire (150 caractères maximum).';
        }

        $address = trim((string)($data['address'] ?? ''));
        if ($address === '' || mb_strlen($address) > 255) {
            $errors['address'] = "L'adresse est obligatoire (255 caractères maximum).";
        }

        $capacity = filter_var($data['capacity'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 100000],
        ]);
        if ($capacity === false) {
            $errors['capacity'] = 'La capacité doit être un nombre entier supérieur à 0.';
        } elseif ($venueId !== null) {
            // editing: the venue must still be able to host its biggest event
            $stmt = db()->prepare('SELECT MAX(max_capacity) FROM events WHERE venue_id = ?');
            $stmt->execute([$venueId]);
            $biggest = $stmt->fetchColumn();
            if ($biggest !== null && $biggest !== false && $capacity < (int)$biggest) {
                $errors['capacity'] = "Capacité inférieure à celle d'un événement déjà programmé dans ce lieu ("
                    . (int)$biggest . ' places maximum).';
            }
        }

        $description = trim((string)($data['description'] ?? ''));
        if (mb_strlen($description) > 2000) {
            $errors['description'] = 'La description est trop longue (2000 caractères maximum).';
        }

        return $errors;
    }

    /** Inserts a venue and returns its new id. Call validate() first. */
    public static function create(array $data): int
    {
        $stmt = db()->prepare(
            'INSERT INTO venues (name, address, capacity, description) VALUES (?, ?, ?, ?)'
        );
        $description = trim((string)($data['description'] ?? ''));
        $stmt->execute([
            trim((string)$data['name']),
            trim((string)$data['address']),
            (int)$data['capacity'],
            $description === '' ? null : $description,
        ]);
        return (int)db()->lastInsertId();
    }

    /**
     * Updates a venue. Call validate() with the venue id first.
     */
    public static function update(int $id, array $data): void
    {
        $stmt = db()->prepare(
            'UPDATE venues SET name = ?, address = ?, capacity = ?, description = ? WHERE id = ?'
        );
        $description = trim((string)($data['description'] ?? ''));
        $stmt->execute([
            trim((string)$data['name']),
            trim((string)$data['address']),
            (int)$data['capacity'],
            $description === '' ? null : $description,
            $id,
        ]);
    }

    /**
     * Deletes a venue. Returns false if events still use it
     * (ON DELETE RESTRICT: MySQL error 1451), so the page can show a French message.
     * Any other SQL error is rethrown.
     */
    public static function delete(int $id): bool
    {
        try {
            $stmt = db()->prepare('DELETE FROM venues WHERE id = ?');
            $stmt->execute([$id]);
            return true;
        } catch (PDOException $ex) {
            if (($ex->errorInfo[1] ?? 0) === 1451) {
                return false;
            }
            throw $ex;
        }
    }
}