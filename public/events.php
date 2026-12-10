<?php

declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../models/Event.php';

require_login();                 // les événements sont réservés aux connectés

$perPage  = 9;                                   // événements par page
$showPast = ($_GET['view'] ?? '') === 'past';    // false = à venir (par défaut)

// Filtres saisis par l'utilisateur (Event::search les valide avant usage)
$filters = [
    'q'        => trim((string)($_GET['q'] ?? '')),
    'from'     => trim((string)($_GET['from'] ?? '')),
    'to'       => trim((string)($_GET['to'] ?? '')),
    'venue_id' => trim((string)($_GET['venue_id'] ?? '')),
];
$searchFilters = $filters + ['when' => $showPast ? 'past' : 'upcoming'];

// Pagination : nombre total, nombre de pages, page demandée (entre 1 et le maximum)
$total = Event::countSearch($searchFilters);
$pages = max(1, (int)ceil($total / $perPage));
$page  = (int)filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'default' => 1],
]);
$page = min($page, $pages);

$events = Event::search($searchFilters, $perPage, ($page - 1) * $perPage);
$venues = Venue::findAll();

// Paramètres à conserver dans les liens (filtres non vides)
$filterQuery = array_filter($filters, fn(string $v): bool => $v !== '');
$baseQuery   = $showPast ? $filterQuery + ['view' => 'past'] : $filterQuery;
$upcomingUrl = 'events.php' . ($filterQuery === [] ? '' : '?' . http_build_query($filterQuery));
$pastUrl     = 'events.php?' . http_build_query($filterQuery + ['view' => 'past']);

$pageTitle = 'Événements';
require __DIR__ . '/../includes/header.php';
?>
<main class="container">
    <header class="page-header">
        <div>
            <h1><?= $showPast ? 'Événements passés' : 'Événements à venir' ?></h1>
            <p class="page-lead"><?= $total ?> évènement<?= $total > 1 ? 's' : '' ?> <?= $showPast ? 'passé' . ($total > 1 ? 's' : '') : 'à découvrir' ?></p>
        </div>
        <?php if (in_array(current_user()['role'], ['organizer', 'admin'], true)): ?>
            <a class="btn btn--primary" href="event_create.php">+ Créer un évènement</a>
        <?php endif; ?>
    </header>

    <nav class="segmented" aria-label="Période des évènements">
        <a class="segmented-item<?= $showPast ? '' : ' is-active' ?>" href="<?= e($upcomingUrl) ?>"<?= $showPast ? '' : ' aria-current="page"' ?>>À venir</a>
        <a class="segmented-item<?= $showPast ? ' is-active' : '' ?>" href="<?= e($pastUrl) ?>"<?= $showPast ? ' aria-current="page"' : '' ?>>Passés</a>
    </nav>

    <form method="get" class="card filter-bar" role="search">
        <?php if ($showPast): ?>
            <input type="hidden" name="view" value="past">
        <?php endif; ?>

        <div class="form-group filter-keyword">
            <label for="q">Mot-clé</label>
            <input id="q" name="q" type="search" value="<?= e($filters['q']) ?>" placeholder="Titre ou description">
        </div>

        <div class="form-group">
            <label for="from">Du</label>
            <input id="from" name="from" type="date" value="<?= e($filters['from']) ?>">
        </div>

        <div class="form-group">
            <label for="to">Au</label>
            <input id="to" name="to" type="date" value="<?= e($filters['to']) ?>">
        </div>

        <div class="form-group">
            <label for="venue_id">Lieu</label>
            <select id="venue_id" name="venue_id">
                <option value="">Tous les lieux</option>
                <?php foreach ($venues as $v): ?>
                    <option value="<?= (int)$v['id'] ?>" <?= (string)$v['id'] === $filters['venue_id'] ? 'selected' : '' ?>>
                        <?= e($v['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button class="btn btn--primary" type="submit">Filtrer</button>
            <a class="btn btn--ghost" href="<?= e($showPast ? 'events.php?view=past' : 'events.php') ?>">Réinitialiser</a>
        </div>
    </form>

    <?php if ($events === []): ?>
        <div class="empty-state card">
            <h2>Aucun évènement ne correspond</h2>
            <p>Essayez d'élargir les dates ou de modifier le mot-clé.</p>
            <a class="btn btn--outline" href="<?= e($showPast ? 'events.php?view=past' : 'events.php') ?>">Voir tous les évènements</a>
        </div>
    <?php else: ?>
        <div class="event-grid">
            <?php foreach ($events as $i => $ev): ?>
                <?php render_event_card($ev, $i); ?>
            <?php endforeach; ?>
        </div>

        <?php if ($pages > 1): ?>
            <nav class="pagination" aria-label="Pages">
                <?php if ($page > 1): ?>
                    <a class="btn btn--outline" href="<?= e('events.php?' . http_build_query($baseQuery + ['page' => $page - 1])) ?>">← Précédent</a>
                <?php endif; ?>
                <span class="pagination-status">Page <?= $page ?> sur <?= $pages ?></span>
                <?php if ($page < $pages): ?>
                    <a class="btn btn--outline" href="<?= e('events.php?' . http_build_query($baseQuery + ['page' => $page + 1])) ?>">Suivant →</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
