<?php

declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../models/Event.php';
require_once __DIR__ . '/../models/Attendance.php';

require_login();
$user = current_user();

$eventId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($eventId === false) {
    render_error(404, "Cet événement n'existe pas.");
}

$event = Event::findById($eventId);
if ($event === null) {
    render_error(404, "Cet événement n'existe pas.");
}

if (!Event::canManage($event, $user)) {
    render_error(403, "Vous ne gérez pas les présences de cet événement.");
}

$participants = Attendance::findByEvent($eventId);
$hasStarted = strtotime($event['event_date'] . ' ' . $event['event_time']) <= time();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (!$hasStarted) {
        flash_set('error', "L'événement n'a pas encore commencé : la présence ne peut pas être enregistrée.");
        redirect('event_attendance.php?id=' . $eventId);
    }

    $submitted = $_POST['attendance'] ?? [];
    if (!is_array($submitted)) {
        render_error(400, 'Données invalides.');
    }

    // Indexer les participants confirmés de cet événement (anti-IDOR)
    $allowedIds = [];
    foreach ($participants as $p) {
        $allowedIds[(int)$p['registration_id']] = true;
    }

    $updatedCount = 0;
    foreach ($submitted as $regIdRaw => $value) {
        $regId = filter_var($regIdRaw, FILTER_VALIDATE_INT);
        if ($regId === false || !isset($allowedIds[$regId])) {
            continue;
        }
        if ($value !== '1' && $value !== '0') {
            continue;
        }

        $result = Attendance::mark($regId, $value === '1', (int)$user['id']);
        if (!$result['ok']) {
            flash_set('error', $result['message']);
            redirect('event_attendance.php?id=' . $eventId);
        }
        $updatedCount++;
    }

    if ($updatedCount > 0) {
        flash_set('success', 'Présences enregistrées avec succès.');
    } else {
        flash_set('error', 'Veuillez sélectionner présent ou absent pour au moins un participant.');
    }
    redirect('event_attendance.php?id=' . $eventId);
}

$pageTitle = 'Feuille de présence';
require __DIR__ . '/../includes/header.php';
?>
<main class="container">
    <header class="page-header">
        <div>
            <h1>Présences : <?= e($event['title']) ?></h1>
            <p class="page-lead">
                <?= e(fr_date_parts((string)$event['event_date'])['long']) ?> à <?= e(substr((string)$event['event_time'], 0, 5)) ?>,
                <?= e($event['venue_name']) ?>
            </p>
        </div>
        <a class="btn btn--outline" href="event_attendance_pdf.php?id=<?= (int)$event['id'] ?>">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg>
            Télécharger la liste PDF
        </a>
    </header>

    <?php if (!$hasStarted): ?>
        <div class="flash flash-info" role="status">L'évènement n'a pas encore commencé : l'enregistrement des présences sera disponible dès son début.</div>
    <?php endif; ?>

    <?php if ($participants === []): ?>
        <div class="empty-state card">
            <h2>Aucun participant confirmé</h2>
            <p>Les présences pourront être saisies dès qu'une inscription sera confirmée.</p>
        </div>
    <?php else: ?>
        <form method="post" data-submit-loading>
            <?= csrf_field() ?>
            <div class="table-wrap card">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col">Participant</th>
                            <th scope="col">E-mail</th>
                            <th scope="col">Présence</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($participants as $p): ?>
                            <?php $regId = (int)$p['registration_id']; ?>
                            <tr>
                                <td data-label="Participant"><strong><?= e($p['user_name']) ?></strong></td>
                                <td data-label="E-mail"><?= e($p['user_email']) ?></td>
                                <td data-label="Présence">
                                    <div class="choice-pills" role="radiogroup" aria-label="Présence de <?= e($p['user_name']) ?>">
                                        <label class="choice-pill choice-pill--yes">
                                            <input type="radio" name="attendance[<?= $regId ?>]" value="1"
                                                   <?= $p['present'] === 1 ? 'checked' : '' ?> <?= !$hasStarted ? 'disabled' : '' ?>>
                                            <span>Présent</span>
                                        </label>
                                        <label class="choice-pill choice-pill--no">
                                            <input type="radio" name="attendance[<?= $regId ?>]" value="0"
                                                   <?= $p['present'] === 0 ? 'checked' : '' ?> <?= !$hasStarted ? 'disabled' : '' ?>>
                                            <span>Absent</span>
                                        </label>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($hasStarted): ?>
                <div class="btn-row">
                    <button type="submit" class="btn btn--primary">Enregistrer les présences</button>
                </div>
            <?php endif; ?>
        </form>
    <?php endif; ?>

    <p class="btn-row"><a class="btn btn--ghost" href="my_events.php">← Retour à mes évènements</a></p>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
