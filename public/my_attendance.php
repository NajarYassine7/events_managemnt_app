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
    <h1>Mon historique de participation</h1>

    <?php if ($history === []): ?>
        <p>Vous n'avez encore aucune participation confirmée.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Événement</th>
                    <th>Date</th>
                    <th>Heure</th>
                    <th>Lieu</th>
                    <th>Statut de présence</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($history as $item): ?>
                    <tr>
                        <td>
                            <a href="event.php?id=<?= (int)$item['event_id'] ?>">
                                <?= e($item['title']) ?>
                            </a>
                        </td>
                        <td><?= e($item['event_date']) ?></td>
                        <td><?= e(substr((string)$item['event_time'], 0, 5)) ?></td>
                        <td><?= e($item['venue_name']) ?></td>
                        <td>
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
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>