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

$pageTitle = 'Événements';
require __DIR__ . '/../includes/header.php';
?>
<main class="container">
    <h1><?= $showPast ? 'Événements passés' : 'Événements à venir' ?></h1>

    <?php if (in_array(current_user()['role'], ['organizer', 'admin'], true)): ?>
        <div class="btn-row">
            <a class="btn-nav-primary" href="event_create.php">+ Créer un événement</a>
        </div>
    <?php endif; ?>

    <form method="get" class="card">
        <?php if ($showPast): ?>
            <input type="hidden" name="view" value="past">
        <?php endif; ?>

        <label for="q">Mot-clé</label>
        <input id="q" name="q" value="<?= e($filters['q']) ?>">

        <label for="from">Du</label>
        <input id="from" name="from" type="date" value="<?= e($filters['from']) ?>">

        <label for="to">Au</label>
        <input id="to" name="to" type="date" value="<?= e($filters['to']) ?>">

        <label for="venue_id">Lieu</label>
        <select id="venue_id" name="venue_id">
            <option value="">Tous les lieux</option>
            <?php foreach ($venues as $v): ?>
                <option value="<?= (int)$v['id'] ?>" <?= (string)$v['id'] === $filters['venue_id'] ? 'selected' : '' ?>>
                    <?= e($v['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <div class="btn-row">
            <button class="btn-nav-primary" type="submit">Filtrer</button>
            <a class="btn-nav-outline" href="<?= $showPast ? 'events.php?view=past' : 'events.php' ?>">Réinitialiser</a>
        </div>
    </form>

    <p>
        <?php if ($showPast): ?>
            <a href="<?= e('events.php' . ($filterQuery === [] ? '' : '?' . http_build_query($filterQuery))) ?>">← Voir les événements à venir</a>
        <?php else: ?>
            <a href="<?= e('events.php?' . http_build_query($filterQuery + ['view' => 'past'])) ?>">Voir les passés</a>
        <?php endif; ?>
    </p>

    <?php if ($events === []): ?>
        <p>Aucun événement ne correspond.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr><th>Titre</th><th>Date</th><th>Heure</th><th>Lieu</th><th>Places</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($events as $ev): ?>
                <tr>
                    <td><?= e($ev['title']) ?></td>
                    <td><?= e($ev['event_date']) ?></td>
                    <td><?= e(substr((string)$ev['event_time'], 0, 5)) ?></td>
                    <td><?= e($ev['venue_name']) ?></td>
                    <td><?= (int)$ev['max_capacity'] ?></td>
                    <td><a href="event.php?id=<?= (int)$ev['id'] ?>">Détails</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ($pages > 1): ?>
            <div class="btn-row">
                <?php if ($page > 1): ?>
                    <a class="btn-nav-outline" href="<?= e('events.php?' . http_build_query($baseQuery + ['page' => $page - 1])) ?>">← Précédent</a>
                <?php endif; ?>
                <span>Page <?= $page ?> sur <?= $pages ?> (<?= $total ?> événements)</span>
                <?php if ($page < $pages): ?>
                    <a class="btn-nav-outline" href="<?= e('events.php?' . http_build_query($baseQuery + ['page' => $page + 1])) ?>">Suivant →</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>