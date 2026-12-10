<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

/**
 * Run with:  /mnt/c/xampp/php/php.exe tests/pdf_test.php
 * Writes tests/out_attendance.pdf and tests/out_attendance_long.pdf: open them and check
 * accents, signature column and page numbers by eye.
 */
require __DIR__ . '/../includes/pdf_attendance.php';

function check(string $label, bool $ok): void
{
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . PHP_EOL;
}

$event = [
    'title'      => "Conférence sur l'intelligence artificielle à l'Université",
    'event_date' => '2026-12-15',
    'event_time' => '14:30:00',
    'venue_name' => 'Amphi Ibn Khaldoun',
];
$participants = [
    ['user_name' => 'Élodie Bénard',    'user_email' => 'elodie@example.com'],
    ['user_name' => 'Noussaïba Zaïdi',  'user_email' => 'noussaiba@example.com'],
    ['user_name' => 'François Müller',  'user_email' => 'francois@example.com'],
    ['user_name' => "Zoë O'Brien <b>",  'user_email' => 'zoe@example.com'],   // quote and HTML are escaped
];

$pdf = build_attendance_pdf($event, $participants);
file_put_contents(__DIR__ . '/out_attendance.pdf', $pdf);
check('PDF generated (starts with %PDF)', str_starts_with($pdf, '%PDF'));

// Many rows: several pages, header repeats, page numbers
$many = [];
for ($i = 1; $i <= 80; $i++) {
    $many[] = ['user_name' => "Participant Éléonore $i", 'user_email' => "p$i@example.com"];
}
$long = build_attendance_pdf($event, $many);
file_put_contents(__DIR__ . '/out_attendance_long.pdf', $long);
check('long PDF generated', str_starts_with($long, '%PDF') && strlen($long) > strlen($pdf));

check('empty list does not crash', str_starts_with(build_attendance_pdf($event, []), '%PDF'));

echo PHP_EOL . 'Done. Open tests/out_attendance*.pdf to check the result.' . PHP_EOL;