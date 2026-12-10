<?php

/**
 * Crée une couverture illustrée pour chaque évènement qui n'en a pas.
 * Usage (en ligne de commande) :  php scripts/generate_event_covers.php
 * - N'écrase jamais une photo existante ni une couverture valide.
 * - Ne modifie que la colonne cover_image des évènements sans image.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/covers.php';

$pdo = db();
$rows = $pdo->query('SELECT id, title, description, cover_image FROM events ORDER BY id')->fetchAll();
$update = $pdo->prepare('UPDATE events SET cover_image = ? WHERE id = ?');

$created = 0;
$kept = 0;
foreach ($rows as $row) {
    $current = $row['cover_image'];
    if (is_string($current) && $current !== '' && is_file(public_dir() . '/' . $current)) {
        $kept++;
        continue;
    }
    $path = write_event_cover((int)$row['id'], (string)$row['title'], (string)($row['description'] ?? ''));
    $update->execute([$path, (int)$row['id']]);
    $created++;
}

// Illustration de secours utilisée quand un évènement n'a pas d'image.
$dir = public_dir() . '/' . COVER_DIR;
if (!is_dir($dir)) {
    mkdir($dir, 0755, true);
}
file_put_contents($dir . '/default.svg', event_cover_svg('general'));

echo "Couvertures créées : {$created}, conservées : {$kept}\n";
