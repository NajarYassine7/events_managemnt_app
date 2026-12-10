<?php

declare(strict_types=1);

/**
 * Télécharge la liste de présence d'un évènement en PDF.
 * URL : event_attendance_pdf.php?id=<event_id>
 * Accès : l'organisateur de l'évènement ou un admin (comme event_registrations.php).
 *
 * Rien ne doit être envoyé avant les en-têtes du PDF : ce fichier n'a pas de
 * balise de fermeture PHP, et le tampon de sortie est vidé avant l'envoi.
 */
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../models/Event.php';
require_once __DIR__ . '/../models/Attendance.php';

require_login();
$user = current_user();

$eventId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($eventId === false || $eventId === null) {
    render_error(404, "Cet évènement n'existe pas.");
}

$event = Event::findById($eventId);
if ($event === null) {
    render_error(404, "Cet évènement n'existe pas.");
}
if (!Event::canManage($event, $user)) {
    render_error(403, "Vous ne gérez pas cet évènement.");
}

if (!is_file(__DIR__ . '/../vendor/autoload.php')) {
    render_error(500, "Le module PDF n'est pas installé. Lancez « composer install » à la racine du projet.");
}
require_once __DIR__ . '/../includes/pdf_attendance.php';

$info = Attendance::eventInfo($eventId);
if ($info === null) {
    render_error(404, "Cet évènement n'existe pas.");
}

try {
    $pdf = build_attendance_pdf($info, Attendance::findByEvent($eventId));
} catch (Throwable $ex) {
    error_log('PDF de présence (évènement ' . $eventId . ') : ' . $ex->getMessage());
    render_error(500, "La génération du PDF a échoué. Réessayez plus tard.");
}

// Nom de fichier sans accents ni caractères spéciaux : presence-3-seminaire-erasmus.pdf
$slug = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string)$info['title']);
$slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower((string)$slug)), '-');
$filename = 'presence-' . $eventId . ($slug !== '' ? '-' . substr($slug, 0, 60) : '') . '.pdf';

// Supprime toute sortie accidentelle (espace, echo) avant d'envoyer le fichier.
while (ob_get_level() > 0) {
    ob_end_clean();
}
if (headers_sent($file, $line)) {
    error_log("PDF de présence : en-têtes déjà envoyés par $file:$line");
    exit;
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
echo $pdf;
exit;
