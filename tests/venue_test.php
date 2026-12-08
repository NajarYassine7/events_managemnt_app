<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require __DIR__ . '/../models/Venue.php';

function check(string $label, bool $ok): void
{
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . PHP_EOL;
}

// validation
check('valid data has no errors', Venue::validate([
    'name' => 'Salle test',
    'address' => 'Bâtiment D',
    'capacity' => '40',
]) === []);
check('empty name rejected',      isset(Venue::validate(['name' => '', 'address' => 'x', 'capacity' => 10])['name']));
check('capacity 0 rejected',      isset(Venue::validate(['name' => 'a', 'address' => 'x', 'capacity' => 0])['capacity']));
check('capacity "abc" rejected',  isset(Venue::validate(['name' => 'a', 'address' => 'x', 'capacity' => 'abc'])['capacity']));

// create / find / list
$id = Venue::create(['name' => 'Salle test', 'address' => 'Bâtiment D', 'capacity' => '40', 'description' => '']);
$venue = Venue::findById($id);
check('created venue can be found',   $venue !== null && $venue['name'] === 'Salle test');
check('empty description stored as NULL', $venue !== null && $venue['description'] === null);
check('unknown id returns null',      Venue::findById(999999) === null);
check('findAll contains the new venue', in_array($id, array_column(Venue::findAll(), 'id'), true));

// update
Venue::update($id, ['name' => 'Salle test modifiée', 'address' => 'Bâtiment E', 'capacity' => '30', 'description' => '']);
$updated = Venue::findById($id);
check('update() changes the venue',   $updated !== null && $updated['name'] === 'Salle test modifiée' && (int)$updated['capacity'] === 30);
check('update() stores an empty description as NULL', $updated !== null && $updated['description'] === null);

// editing: the capacity may not drop below the biggest event of the venue
// (seed venue 1 hosts events of 150 and 100 places)
check('capacity below the venue biggest event rejected',
    isset(Venue::validate(['name' => 'x', 'address' => 'y', 'capacity' => '140'], 1)['capacity']));
check('capacity equal to the venue biggest event accepted',
    Venue::validate(['name' => 'x', 'address' => 'y', 'capacity' => '150'], 1) === []);
check('capacity below a free venue events accepted',
    Venue::validate(['name' => 'x', 'address' => 'y', 'capacity' => '10'], $id) === []);

// delete: a venue still used by events cannot be deleted (ON DELETE RESTRICT)
check('deleting a venue used by events returns false (1451)', Venue::delete(1) === false);
check('referenced venue still exists', Venue::findById(1) !== null);

// cleanup so the seed data stays untouched
check('delete() removes an unused venue', Venue::delete($id) === true);
check('test venue cleaned up',        Venue::findById($id) === null);
