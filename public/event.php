<?php

declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../models/Event.php';

require_login();

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$event = $id === false ? null : Event::findById($id);
if ($event === null) {
    render_error(404, "Cet événement n'existe pas.");
}

$canManage = Event::canManage($event, current_user());
$parts = fr_date_parts((string)$event['event_date']);
$isPast = event_is_past($event);

$pageTitle = $event['title'];
require __DIR__ . '/../includes/header.php';
?>
<main class="container">
    <a class="btn btn--ghost btn--sm back-link" href="events.php">← Retour à la liste</a>

    <section class="event-hero">
        <img class="event-hero-img" src="<?= e(event_cover_url($event)) ?>"
             alt="Visuel de l'évènement : <?= e($event['title']) ?>" width="1600" height="900">
        <div class="event-hero-overlay">
            <p class="event-hero-status"><?= $isPast ? 'Évènement passé' : 'Évènement à venir' ?></p>
            <h1><?= e($event['title']) ?></h1>
            <ul class="event-chips">
                <li><?= e($parts['long']) ?></li>
                <li><?= e(substr((string)$event['event_time'], 0, 5)) ?></li>
                <li><?= e($event['venue_name']) ?></li>
                <li><?= (int)$event['max_capacity'] ?> places</li>
            </ul>
        </div>
    </section>

    <div class="event-layout">
        <section class="card event-about">
            <h2>À propos de l'évènement</h2>
            <?php if (trim((string)($event['description'] ?? '')) !== ''): ?>
                <p class="event-description"><?= nl2br(e($event['description'])) ?></p>
            <?php else: ?>
                <p class="muted">Aucune description n'a été ajoutée pour cet évènement.</p>
            <?php endif; ?>

            <dl class="facts">
                <div><dt>Lieu</dt><dd><?= e($event['venue_name']) ?> <span class="muted">(<?= e($event['venue_address']) ?>)</span></dd></div>
                <div><dt>Organisateur</dt><dd><?= e($event['organizer_name']) ?></dd></div>
                <div><dt>Capacité maximale</dt><dd><?= (int)$event['max_capacity'] ?></dd></div>
            </dl>

            <?php if ($canManage): ?>
                <div class="manage-actions">
                    <a class="btn btn--outline" href="event_edit.php?id=<?= (int)$event['id'] ?>">Modifier</a>
                    <a class="btn btn--outline" href="event_registrations.php?event_id=<?= (int)$event['id'] ?>">Gérer les inscriptions</a>
                    <form method="post" action="event_delete.php" class="inline-form js-confirm-delete"
                          data-title="<?= e($event['title']) ?>"
                          data-registrations="<?= Event::registrationCount((int)$event['id']) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$event['id'] ?>">
                        <button type="submit" class="btn btn--danger-outline">Supprimer</button>
                    </form>
                </div>
            <?php endif; ?>
        </section>

        <aside class="event-aside">
            <?php
            $box = __DIR__ . '/../includes/registration_box.php';   // fichier de C
            if (is_file($box)) { require $box; }
            ?>
        </aside>
    </div>

    <?php if ($canManage): ?>
        <?php require __DIR__ . '/../includes/confirm_delete.php'; ?>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
