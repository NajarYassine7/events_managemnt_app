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
    <h1>Présences — <?= e($event['title']) ?></h1>

    <p>
        <?= e($event['event_date']) ?> à <?= e(substr((string)$event['event_time'], 0, 5)) ?>
        — <?= e($event['venue_name']) ?>
    </p>

    <?php if (!$hasStarted): ?>
        <p class="flash flash-error">L'événement n'a pas encore commencé : l'enregistrement des présences sera disponible dès le début de l'événement.</p>
    <?php endif; ?>

    <?php if ($participants === []): ?>
        <p>Aucun participant.</p>
    <?php else: ?>
        <form method="post">
            <?= csrf_field() ?>
            <table>
                <thead>
                    <tr>
                        <th>Participant</th>
                        <th>E-mail</th>
                        <th>Présence</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($participants as $p): ?>
                        <?php $regId = (int)$p['registration_id']; ?>
                        <tr>
                            <td><?= e($p['user_name']) ?></td>
                            <td><?= e($p['user_email']) ?></td>
                            <td>
                                <label style="margin-right: 1rem;">
                                    <input type="radio"
                                           name="attendance[<?= $regId ?>]"
                                           value="1"
                                           <?= $p['present'] === 1 ? 'checked' : '' ?>
                                           <?= !$hasStarted ? 'disabled' : '' ?>>
                                    Présent
                                </label>
                                <label>
                                    <input type="radio"
                                           name="attendance[<?= $regId ?>]"
                                           value="0"
                                           <?= $p['present'] === 0 ? 'checked' : '' ?>
                                           <?= !$hasStarted ? 'disabled' : '' ?>>
                                    Absent
                                </label>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if ($hasStarted): ?>
                <div class="btn-row" style="margin-top: 1rem;">
                    <button type="submit" class="btn-nav-primary">Enregistrer</button>
                </div>
            <?php endif; ?>
        </form>
    <?php endif; ?>

    <p style="margin-top: 1.5rem;">
        <a class="btn-nav-outline" href="my_events.php">Retour à mes événements</a>
    </p>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>