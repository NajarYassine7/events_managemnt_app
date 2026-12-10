<?php

declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../models/Event.php';

require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    render_error(405, 'Méthode non autorisée.');
}

csrf_check();

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
$event = $id === false ? null : Event::findById($id);
if ($event === null) {
    render_error(404, "Cet événement n'existe pas.");
}
if (!Event::canManage($event, current_user())) {
    render_error(403, "Vous n'avez pas le droit de supprimer cet événement.");
}

// Les inscriptions sont supprimées en cascade avec l'événement : on les compte AVANT.
$registrations = Event::registrationCount((int)$event['id']);

Event::delete((int)$event['id']);
// La photo n'a plus d'utilité une fois l'évènement supprimé : on libère le disque.
delete_event_image($event['cover_image'] ?? null);

$message = 'Événement supprimé.';
if ($registrations > 0) {
    $message = 'Événement supprimé, ainsi que ' . $registrations
        . ' inscription' . ($registrations > 1 ? 's' : '') . '.';
}
flash_set('success', $message);
redirect('my_events.php');
