<?php

declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../models/Event.php';
require_once __DIR__ . '/../models/Registration.php';

require_login();

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$event = $id === false ? null : Event::findById($id);
if ($event === null) {
    render_error(404, "Cet événement n'existe pas.");
}
if (!Event::canManage($event, current_user())) {
    render_error(403, "Vous n'avez pas le droit de modifier cet événement.");
}

$venues = Venue::findAll();
$errors = [];
$old = [
    'title'        => (string)$event['title'],
    'description'  => (string)($event['description'] ?? ''),
    'event_date'   => (string)$event['event_date'],
    'event_time'   => substr((string)$event['event_time'], 0, 5),
    'venue_id'     => (string)$event['venue_id'],
    'max_capacity' => (string)$event['max_capacity'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($old as $key => $_) {
        $old[$key] = trim((string)($_POST[$key] ?? ''));
    }

    $errors = Event::validate($old, (int)$event['id']);

    // Une nouvelle photo est facultative : sans envoi, la photo actuelle est conservée.
    $photo = $_FILES['cover_image'] ?? ['error' => UPLOAD_ERR_NO_FILE];
    $replacing = (int)($photo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if ($replacing) {
        $photoError = validate_event_image($photo);
        if ($photoError !== null) {
            $errors['cover_image'] = $photoError;
        }
    }

    if ($errors === []) {
        $newCover = null;
        if ($replacing) {
            $newCover = store_event_image($photo);
            if ($newCover === null) {
                $errors['cover_image'] = "Impossible d'enregistrer la photo sur le serveur.";
            }
        }
    }

    if ($errors === []) {
        try {
            Event::update((int)$event['id'], $old);
            if ($newCover !== null) {
                Event::setCoverImage((int)$event['id'], $newCover);
            }
        } catch (Throwable $ex) {
            if ($newCover !== null) {
                delete_event_image($newCover);   // pas de fichier orphelin si la mise à jour échoue
            }
            throw $ex;
        }

        // L'ancienne photo n'est plus utilisée : on la supprime du serveur.
        if ($newCover !== null) {
            delete_event_image($event['cover_image'] ?? null);
        }

        // Capacité augmentée : des places se libèrent, la liste d'attente avance.
        $promoted = [];
        if ((int)$old['max_capacity'] > (int)$event['max_capacity']) {
            $promoted = Registration::promoteNext((int)$event['id']);
        }

        $message = 'Événement mis à jour avec succès.';
        if ($promoted !== []) {
            $count = count($promoted);
            $message .= ' ' . $count . ' personne' . ($count > 1 ? 's' : '')
                . " de la liste d'attente "
                . ($count > 1 ? 'sont passées' : 'est passée')
                . ' en attente de validation.';
        }
        flash_set('success', $message);
        redirect('event.php?id=' . (int)$event['id']);
    }
}

$coverRequired = false;
$coverCurrentUrl = event_cover_url($event);
$coverError = $errors['cover_image'] ?? null;

$pageTitle = 'Modifier : ' . $event['title'];
require __DIR__ . '/../includes/header.php';
?>
<main class="container page-narrow">
    <header class="page-header">
        <div>
            <h1>Modifier l'évènement</h1>
            <p class="page-lead"><?= e($event['title']) ?></p>
        </div>
        <a class="btn btn--ghost" href="event.php?id=<?= (int)$event['id'] ?>">Retour à l'évènement</a>
    </header>

    <form method="post" enctype="multipart/form-data" class="card form-card" novalidate data-submit-loading>
        <?= csrf_field() ?>

        <div class="form-grid">
            <div class="form-group form-group--wide">
                <label for="title">Titre</label>
                <input id="title" name="title" value="<?= e($old['title']) ?>" required maxlength="150">
                <?php if (isset($errors['title'])): ?><div class="field-error"><?= e($errors['title']) ?></div><?php endif; ?>
            </div>

            <div class="form-group form-group--wide">
                <label for="description">Description</label>
                <textarea id="description" name="description" rows="4"><?= e($old['description']) ?></textarea>
                <?php if (isset($errors['description'])): ?><div class="field-error"><?= e($errors['description']) ?></div><?php endif; ?>
            </div>

            <?php require __DIR__ . '/../includes/cover_field.php'; ?>

            <div class="form-group">
                <label for="event_date">Date</label>
                <input id="event_date" name="event_date" type="date" value="<?= e($old['event_date']) ?>" required>
                <?php if (isset($errors['event_date'])): ?><div class="field-error"><?= e($errors['event_date']) ?></div><?php endif; ?>
            </div>

            <div class="form-group">
                <label for="event_time">Heure</label>
                <input id="event_time" name="event_time" type="time" value="<?= e($old['event_time']) ?>" required>
                <?php if (isset($errors['event_time'])): ?><div class="field-error"><?= e($errors['event_time']) ?></div><?php endif; ?>
            </div>

            <div class="form-group">
                <label for="venue_id">Lieu</label>
                <select id="venue_id" name="venue_id" required>
                    <option value="">-- Choisir un lieu --</option>
                    <?php foreach ($venues as $v): ?>
                        <option value="<?= (int)$v['id'] ?>" <?= (string)$v['id'] === $old['venue_id'] ? 'selected' : '' ?>>
                            <?= e($v['name']) ?> (<?= (int)$v['capacity'] ?> places)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['venue_id'])): ?><div class="field-error"><?= e($errors['venue_id']) ?></div><?php endif; ?>
            </div>

            <div class="form-group">
                <label for="max_capacity">Capacité maximale</label>
                <input id="max_capacity" name="max_capacity" type="number" min="1" value="<?= e($old['max_capacity']) ?>" required>
                <?php if (isset($errors['max_capacity'])): ?><div class="field-error"><?= e($errors['max_capacity']) ?></div><?php endif; ?>
            </div>
        </div>

        <div class="form-actions">
            <button class="btn btn--primary" type="submit">Enregistrer</button>
            <a class="btn btn--ghost" href="event.php?id=<?= (int)$event['id'] ?>">Annuler</a>
        </div>
    </form>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
