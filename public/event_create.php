<?php

declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../models/Event.php';

require_role(['organizer']);     // l'admin passe aussi ; un participant reçoit 403
$user = current_user();
$venues = Venue::findAll();

$errors = [];
$old = ['title' => '', 'description' => '', 'event_date' => '',
        'event_time' => '', 'venue_id' => '', 'max_capacity' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();                // jeton CSRF vérifié en premier
    foreach ($old as $key => $_) {
        $old[$key] = trim((string)($_POST[$key] ?? ''));
    }

    $errors = Event::validate($old);

    // La photo est vérifiée (type réel, taille, image décodable) avant tout enregistrement.
    $photo = $_FILES['cover_image'] ?? ['error' => UPLOAD_ERR_NO_FILE];
    $photoError = validate_event_image($photo);
    if ($photoError !== null) {
        $errors['cover_image'] = $photoError;
    }

    if ($errors === []) {
        $coverPath = store_event_image($photo);
        if ($coverPath === null) {
            $errors['cover_image'] = "Impossible d'enregistrer la photo sur le serveur.";
        } else {
            try {
                Event::create($old + ['cover_image' => $coverPath], (int)$user['id']);
            } catch (Throwable $ex) {
                delete_event_image($coverPath);   // pas de fichier orphelin si l'insertion échoue
                throw $ex;
            }
            flash_set('success', 'Événement créé avec succès.');
            redirect('events.php');
        }
    }
    // sinon : on réaffiche le formulaire avec $old (ce que l'utilisateur a saisi)
}

$coverRequired = true;
$coverCurrentUrl = '';
$coverError = $errors['cover_image'] ?? null;

$pageTitle = 'Créer un événement';
require __DIR__ . '/../includes/header.php';
?>
<main class="container page-narrow">
    <header class="page-header">
        <div>
            <h1>Créer un évènement</h1>
            <p class="page-lead">Renseignez les informations et ajoutez une photo qui donnera envie de venir.</p>
        </div>
        <a class="btn btn--ghost" href="events.php">Annuler</a>
    </header>

    <form method="post" enctype="multipart/form-data" class="card form-card" novalidate data-submit-loading>
        <?= csrf_field() ?>

        <div class="form-grid">
            <div class="form-group form-group--wide">
                <label for="title">Titre</label>
                <input id="title" name="title" value="<?= e($old['title']) ?>" required maxlength="150"
                       <?= isset($errors['title']) ? 'aria-invalid="true"' : '' ?>>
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
            <button class="btn btn--primary" type="submit">Créer l'évènement</button>
            <a class="btn btn--ghost" href="events.php">Annuler</a>
        </div>
    </form>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
