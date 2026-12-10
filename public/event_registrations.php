<?php

declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../models/Event.php';
require_once __DIR__ . '/../models/Registration.php';

require_login();
$user = current_user();

// POST: confirm or reject ONE registration. The event is derived from the registration
// itself, never from a client-sent event_id (no IDOR with a forged event id).
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $registrationId = filter_var($_POST['registration_id'] ?? null, FILTER_VALIDATE_INT);
    $registration = $registrationId === false ? null : Registration::findById($registrationId);
    if ($registration === null) {
        render_error(404, 'Inscription introuvable.');
    }

    $event = Event::findById((int)$registration['event_id']);
    if ($event === null) {
        render_error(404, "Cet événement n'existe pas.");
    }
    if (!Event::canManage($event, $user)) {
        render_error(403, "Vous ne gérez pas les inscriptions de cet événement.");
    }

    $action = (string)($_POST['action'] ?? '');
    if ($action === 'confirm') {
        $result = Registration::confirm((int)$registration['id']);
    } elseif ($action === 'reject') {
        $result = Registration::reject((int)$registration['id']);
    } else {
        render_error(400, 'Action inconnue.');
    }

    if (!$result['ok'] && $result['code'] === 404) {
        render_error(404, $result['message']);
    }
    flash_set($result['ok'] ? 'success' : 'error', $result['message']);
    redirect('event_registrations.php?event_id=' . (int)$event['id']);
}

// GET: the event id comes from the query string and must be manageable by this user.
$eventId = filter_var($_GET['event_id'] ?? null, FILTER_VALIDATE_INT);
if ($eventId === false) {
    render_error(404, "Cet événement n'existe pas.");
}
$event = Event::findById($eventId);
if ($event === null) {
    render_error(404, "Cet événement n'existe pas.");
}
if (!Event::canManage($event, $user)) {
    render_error(403, "Vous ne gérez pas les inscriptions de cet événement.");
}

$registrations = Registration::findByEvent($eventId);
$seatsTaken    = Registration::seatsTaken($eventId);
$waitlistCount = Registration::waitlistCount($eventId);
$isPast        = Registration::eventIsPast($eventId);

$pendingCount = 0;
foreach ($registrations as $r) {
    if ($r['status'] === 'pending') {
        $pendingCount++;
    }
}

/** 2026-11-20 09:20:00 -> 20/11/2026 09:20 */
function er_format_datetime(string $value): string
{
    $d = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value);
    return $d === false ? $value : $d->format('d/m/Y H:i');
}

$pageTitle = 'Gérer les inscriptions';
require __DIR__ . '/../includes/header.php';
?>
<main class="container">
    <h1>Inscriptions — <?= e($event['title']) ?></h1>

    <p>
        <?= e($event['event_date']) ?> à <?= e(substr((string)$event['event_time'], 0, 5)) ?>
        — <?= e($event['venue_name']) ?>
    </p>
    <p>
        <strong>Places :</strong> <?= $seatsTaken ?> / <?= (int)$event['max_capacity'] ?> réservées
        — <strong>En attente :</strong> <?= $pendingCount ?>
        — <strong>Liste d'attente :</strong> <?= $waitlistCount ?>
    </p>

    <div class="btn-row">
        <a class="btn btn--outline" href="event_attendance_pdf.php?id=<?= (int)$event['id'] ?>">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg>
            Télécharger la liste PDF
        </a>
    </div>

    <?php if ($isPast): ?>
        <p>Cet événement est passé : la page est en lecture seule.</p>
    <?php endif; ?>

    <?php if ($registrations === []): ?>
        <p>Aucune inscription pour le moment.</p>
    <?php else: ?>
        <div class="table-wrap card">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Participant</th>
                    <th>E-mail</th>
                    <th>Inscrit le</th>
                    <th>Statut</th>
                    <th>Position</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($registrations as $r): ?>
                    <tr>
                        <td data-label="Participant"><?= e($r['user_name']) ?></td>
                        <td data-label="E-mail"><?= e($r['user_email']) ?></td>
                        <td data-label="Inscrit le"><?= e(er_format_datetime((string)$r['registered_at'])) ?></td>
                        <td data-label="Statut">
                            <span class="badge badge-<?= e($r['status']) ?>">
                                <?= e(Registration::statusLabel($r['status'])) ?>
                            </span>
                        </td>
                        <td data-label="Position">
                            <?= $r['waitlist_position'] !== null ? (int)$r['waitlist_position'] : '—' ?>
                        </td>
                        <td class="cell-actions">
                            <div class="row-actions">
                            <?php if (!$isPast && $r['status'] === 'pending'): ?>
                                <form method="post" class="inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="confirm">
                                    <input type="hidden" name="registration_id" value="<?= (int)$r['id'] ?>">
                                    <button type="submit" class="btn btn--primary btn--sm">Confirmer</button>
                                </form>
                            <?php endif; ?>

                            <?php if (!$isPast && in_array($r['status'], ['pending', 'confirmed', 'waitlisted'], true)): ?>
                                <form method="post" class="inline"
                                    onsubmit="return confirm('Refuser cette inscription ?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="reject">
                                    <input type="hidden" name="registration_id" value="<?= (int)$r['id'] ?>">
                                    <button type="submit" class="btn btn--danger-outline btn--sm">Refuser</button>
                                </form>
                            <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>

    <p><a class="btn btn--ghost" href="my_events.php">← Retour à mes évènements</a></p>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
