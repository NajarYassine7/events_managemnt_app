<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Builds the attendance-sheet PDF and returns its bytes.
 * $event: ['title', 'event_date' (Y-m-d), 'event_time' (H:i:s), 'venue_name'] (see Attendance::eventInfo)
 * $participants: rows of Attendance::findByEvent (user_name, user_email used)
 */
function build_attendance_pdf(array $event, array $participants): string
{
    $h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

    $date = DateTime::createFromFormat('Y-m-d', (string)$event['event_date']);
    $dateLabel = $date ? $date->format('d/m/Y') : (string)$event['event_date'];
    $timeLabel = substr((string)$event['event_time'], 0, 5);

    $rows = '';
    foreach (array_values($participants) as $i => $p) {
        $rows .= '<tr><td class="num">' . ($i + 1) . '</td>'
               . '<td>' . $h($p['user_name']) . '</td>'
               . '<td>' . $h($p['user_email']) . '</td>'
               . '<td class="sig"></td></tr>';
    }
    if ($rows === '') {
        $rows = '<tr><td colspan="4" class="empty">Aucun participant confirmé.</td></tr>';
    }

    $html = '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><style>
        @page { margin: 40px 40px 60px 40px; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #222; }
        h1 { font-size: 18px; margin: 0 0 6px; }
        .meta { margin: 0 0 14px; color: #444; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th, td { border: 1px solid #555; padding: 7px 6px; text-align: left; }
        th { background: #e8e8e8; }
        td.num { width: 28px; text-align: center; }
        td.sig { width: 150px; height: 26px; }
        td.empty { text-align: center; color: #777; }
    </style></head><body>
        <h1>Liste de présence : ' . $h($event['title']) . '</h1>
        <p class="meta">Date : ' . $h($dateLabel) . ' à ' . $h($timeLabel)
        . ' &nbsp;|&nbsp; Lieu : ' . $h($event['venue_name'])
        . ' &nbsp;|&nbsp; Participants : ' . count($participants) . '</p>
        <table>
            <thead><tr><th>#</th><th>Nom</th><th>E-mail</th><th>Signature</th></tr></thead>
            <tbody>' . $rows . '</tbody>
        </table>
    </body></html>';

    $options = new Options();
    $options->set('defaultFont', 'DejaVu Sans');   // DejaVu has the accented characters
    $options->set('isRemoteEnabled', false);

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
    $dompdf->getCanvas()->page_text(265, 810, 'Page {PAGE_NUM} / {PAGE_COUNT}', $font, 9, [0.2, 0.2, 0.2]);

    return $dompdf->output();
}