<?php

declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../models/Event.php';

require_role(['organizer']);
$user = current_user();

// L'admin voit tous les événements ; l'organisateur seulement les siens.
$filters = $user['role'] === 'admin' ? [] : ['organizer_id' => (int)$user['id']];
// Une seule requête : événements + places prises + inscriptions à valider + liste d'attente
$events = Event::searchWithCounts($filters);

$pageTitle = 'Mes événements';
require __DIR__ . '/../includes/header.php';
?>
<main class="container">
    <header class="page-header">
        <div>
            <h1><?= $user['role'] === 'admin' ? 'Tous les évènements' : 'Mes évènements' ?></h1>
            <p class="page-lead"><?= count($events) ?> évènement<?= count($events) > 1 ? 's' : '' ?> géré<?= count($events) > 1 ? 's' : '' ?></p>
        </div>
        <a class="btn btn--primary" href="event_create.php">+ Créer un évènement</a>
    </header>

    <?php if ($events === []): ?>
        <div class="empty-state card">
            <h2>Aucun évènement pour le moment</h2>
            <p>Créez votre premier évènement : les participants pourront ensuite s'y inscrire.</p>
            <a class="btn btn--primary" href="event_create.php">Créer un évènement</a>
        </div>
    <?php else: ?>
        <div class="table-wrap card">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Évènement</th>
                        <th scope="col">Date</th>
                        <th scope="col">Lieu</th>
                        <th scope="col">Places</th>
                        <th scope="col">À valider</th>
                        <th scope="col">Attente</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($events as $ev): ?>
                    <tr>
                        <td data-label="Évènement">
                            <div class="title-cell">
                                <img class="thumb" src="<?= e(event_cover_url($ev)) ?>" alt="" width="64" height="40" loading="lazy">
                                <span class="title-cell-text"><?= e($ev['title']) ?></span>
                            </div>
                        </td>
                        <td data-label="Date"><?= e(date('d/m/Y', strtotime((string)$ev['event_date']))) ?> · <?= e(substr((string)$ev['event_time'], 0, 5)) ?></td>
                        <td data-label="Lieu"><?= e($ev['venue_name']) ?></td>
                        <td data-label="Places"><?= (int)$ev['seats_taken'] ?> / <?= (int)$ev['max_capacity'] ?></td>
                        <td data-label="À valider"><?= (int)$ev['pending_count'] ?></td>
                        <td data-label="Attente"><?= (int)$ev['waitlisted_count'] ?></td>
                        <td class="cell-actions">
                            <div class="btn-row btn-row--compact">
                                <a class="btn btn--outline btn--sm" href="event.php?id=<?= (int)$ev['id'] ?>">Détails</a>
                                <a class="btn btn--outline btn--sm" href="event_edit.php?id=<?= (int)$ev['id'] ?>">Modifier</a>
                                <?php if (Event::canManage($ev, $user)): ?>
                                    <a class="btn btn--outline btn--sm" href="event_registrations.php?event_id=<?= (int)$ev['id'] ?>">Inscriptions</a>
                                    <a class="btn btn--outline btn--sm" href="event_attendance.php?id=<?= (int)$ev['id'] ?>">Présences</a>
                                <?php endif; ?>
                                <form method="post" action="event_delete.php" class="inline-form js-confirm-delete"
                                      data-title="<?= e($ev['title']) ?>"
                                      data-registrations="<?= (int)$ev['registrations_total'] ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= (int)$ev['id'] ?>">
                                    <button type="submit" class="btn btn--danger-outline btn--sm">Supprimer</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php require __DIR__ . '/../includes/confirm_delete.php'; ?>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
