<?php

declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../models/Attendance.php';

require_login();
$user = current_user();

$history = Attendance::historyByUser((int)$user['id']);

$pageTitle = 'Mon historique de participation';
require __DIR__ . '/../includes/header.php';
?>
<main class="container">
    <header class="page-header">
        <div>
            <h1>Mon historique de participation</h1>
            <p class="page-lead">Vos inscriptions confirmées et votre présence à chaque évènement.</p>
        </div>
    </header>

    <?php if ($history === []): ?>
        <div class="empty-state card">
            <h2>Aucune participation pour le moment</h2>
            <p>Inscrivez-vous à un évènement : il apparaîtra ici une fois votre inscription confirmée.</p>
            <a class="btn btn--primary" href="events.php">Voir le catalogue</a>
        </div>
    <?php else: ?>
        <div class="table-wrap card">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Évènement</th>
                        <th scope="col">Date</th>
                        <th scope="col">Lieu</th>
                        <th scope="col">Présence</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($history as $item): ?>
                        <tr>
                            <td data-label="Évènement"><a href="event.php?id=<?= (int)$item['event_id'] ?>"><strong><?= e($item['title']) ?></strong></a></td>
                            <td data-label="Date"><?= e(date('d/m/Y', strtotime((string)$item['event_date']))) ?>, <?= e(substr((string)$item['event_time'], 0, 5)) ?></td>
                            <td data-label="Lieu"><?= e($item['venue_name']) ?></td>
                            <td data-label="Présence">
                                <?php if ($item['present'] === 1): ?>
                                    <span class="badge badge-confirmed">Présent</span>
                                <?php elseif ($item['present'] === 0): ?>
                                    <span class="badge badge-rejected">Absent</span>
                                <?php elseif ($item['is_past']): ?>
                                    <span class="badge badge-pending">Non renseigné</span>
                                <?php else: ?>
                                    <span class="badge badge-waitlisted">À venir</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
