<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

/**
 * Run with:  C:\xampp\php\php.exe tests\pdf_test.php
 * Writes tests/out_attendance*.pdf: open them and check accents, signature column
 * and page numbers by eye. Does not touch the database.
 */
require __DIR__ . '/../includes/pdf_attendance.php';

function check(string $label, bool $ok): void
{
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . PHP_EOL;
}

/** Number of pages of a PDF (counts the /Type /Page objects, not /Pages). */
function pdf_pages(string $pdf): int
{
    return (int)preg_match_all('#/Type\s*/Page(?![A-Za-z])#', $pdf);
}

function is_valid_pdf(string $pdf): bool
{
    return str_starts_with($pdf, '%PDF') && str_contains(substr($pdf, -64), '%%EOF');
}

$event = [
    'title'      => "Conférence sur l'intelligence artificielle à l'Université",
    'event_date' => '2026-12-15',
    'event_time' => '14:30:00',
    'venue_name' => 'Amphi Ibn Khaldoun',
];

// ---- 1) accented names ---------------------------------------------------
$accented = [
    ['user_name' => 'Élodie Bénard',     'user_email' => 'elodie@example.com'],
    ['user_name' => 'Noussaïba Zaïdi',   'user_email' => 'noussaiba@example.com'],
    ['user_name' => 'François Müller',   'user_email' => 'francois@example.com'],
    ['user_name' => 'Hélène Çelik',      'user_email' => 'helene@example.com'],
    ['user_name' => 'Zoë Ñuñez-Œuvre',   'user_email' => 'zoe@example.com'],
    ['user_name' => "Zoë O'Brien <b>",   'user_email' => 'zoe2@example.com'],   // quote and HTML are escaped
];

try {
    $pdf = build_attendance_pdf($event, $accented);
    file_put_contents(__DIR__ . '/out_attendance.pdf', $pdf);
    check('accents: PDF generated (starts with %PDF)', str_starts_with($pdf, '%PDF'));
    check('accents: PDF is complete (ends with %%EOF)', is_valid_pdf($pdf));
    check('accents: one page for 6 participants',       pdf_pages($pdf) === 1);
} catch (Throwable $e) {
    check('accents: no exception (' . $e->getMessage() . ')', false);
    $pdf = '';
}

// ---- 2) long list: several pages ----------------------------------------
$many = [];
for ($i = 1; $i <= 80; $i++) {
    $many[] = ['user_name' => "Participant Éléonore $i", 'user_email' => "p$i@example.com"];
}

try {
    $long = build_attendance_pdf($event, $many);
    file_put_contents(__DIR__ . '/out_attendance_long.pdf', $long);
    check('long list (80): PDF generated',             is_valid_pdf($long));
    check('long list (80): bigger than the short PDF', strlen($long) > strlen($pdf));
    check('long list (80): at least 3 pages',          pdf_pages($long) >= 3);

    // Very long: more rows = more pages, still valid
    $huge = [];
    for ($i = 1; $i <= 300; $i++) {
        $huge[] = ['user_name' => "Étudiant Zoë Ñ $i", 'user_email' => "e$i@example.com"];
    }
    $hugePdf = build_attendance_pdf($event, $huge);
    check('very long list (300): valid PDF',           is_valid_pdf($hugePdf));
    check('very long list (300): more pages than 80',  pdf_pages($hugePdf) > pdf_pages($long));
} catch (Throwable $e) {
    check('long list: no exception (' . $e->getMessage() . ')', false);
}

// ---- 3) event without participant ---------------------------------------
try {
    $empty = build_attendance_pdf($event, []);
    file_put_contents(__DIR__ . '/out_attendance_empty.pdf', $empty);
    check('no participant: PDF generated',             is_valid_pdf($empty));
    check('no participant: exactly one page',          pdf_pages($empty) === 1);
    check('no participant: not empty (header + message)', strlen($empty) > 1000);

    // Event with accents and special characters in the title/venue, still no participant
    $weird = $event;
    $weird['title']      = 'Séminaire <script>alert("é")</script> & Cie';
    $weird['venue_name'] = "Salle d'été";
    check('no participant + special title: no crash',  is_valid_pdf(build_attendance_pdf($weird, [])));
} catch (Throwable $e) {
    check('no participant: no exception (' . $e->getMessage() . ')', false);
}

echo PHP_EOL . 'Done. Open tests/out_attendance*.pdf to check the result.' . PHP_EOL;