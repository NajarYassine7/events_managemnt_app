<?php

declare(strict_types=1);

/**
 * Tableau de bord des statistiques (lecture seule), réservé aux admins.
 * Toutes les données viennent de models/Stats.php. Sans données, chaque
 * indicateur affiche 0 : aucune division n'est faite par zéro ici.
 */
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../models/Stats.php';

require_role(['admin']);

$counts     = Stats::countEvents();
$byEvent    = Stats::registrationsByEvent();
$fillRates  = Stats::fillRates();
$topEvents  = Stats::topEvents(5);
$byMonth    = Stats::registrationsByMonth();

// Une ligne par évènement : inscriptions par statut, remplissage et présence.
$rows = [];
foreach ($fillRates as $f) {
    $id = $f['event_id'];
    $rows[] = [
        'id'         => $id,
        'title'      => $f['title'],
        'statuses'   => $byEvent[$id]['statuses'] ?? [],
        'total'      => $byEvent[$id]['total'] ?? 0,
        'confirmed'  => $f['confirmed'],
        'capacity'   => $f['max_capacity'],
        'fill'       => $f['rate'],
        'attendance' => Stats::attendanceRate($id) ?? 0.0,   // null = aucun confirmé → 0
    ];
}

$totalRegistrations = array_sum(array_column($rows, 'total'));
$avgFill = $rows === [] ? 0.0 : round(array_sum(array_column($rows, 'fill')) / count($rows), 1);
$topMax   = max(1, ...array_merge([0], array_column($topEvents, 'total')));
$monthMax = max(1, ...array_merge([0], array_column($byMonth, 'total')));

$statusColumns = [
    'pending'    => 'À valider',
    'confirmed'  => 'Confirmées',
    'waitlisted' => 'Attente',
    'cancelled'  => 'Annulées',
    'rejected'   => 'Refusées',
];

/** 12.5 -> "12,5 %" ; 100.0 -> "100 %" */
function stats_pct(float $value): string
{
    $value = max(0.0, $value);
    $text = rtrim(rtrim(number_format($value, 1, ',', ' '), '0'), ',');
    return $text . ' %';
}

/** "2026-11" -> "nov. 2026" */
function stats_month(string $ym): string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m', $ym);
    return $d === false ? $ym : FR_MONTHS_SHORT[(int)$d->format('n')] . ' ' . $d->format('Y');
}

$pageTitle = 'Statistiques';
require __DIR__ . '/../includes/header.php';
?>
<main class="container">
    <header class="page-header">
        <div>
            <h1>Statistiques</h1>
            <p class="page-lead">Vue d'ensemble des évènements et des inscriptions.</p>
        </div>
    </header>

    <section class="stat-grid" aria-label="Chiffres clés">
        <div class="stat-card card">
            <span class="stat-label">Évènements</span>
            <strong class="stat-value"><?= $counts['total'] ?></strong>
            <span class="stat-note"><?= $counts['upcoming'] ?> à venir, <?= $counts['past'] ?> passé<?= $counts['past'] > 1 ? 's' : '' ?></span>
        </div>
        <div class="stat-card card">
            <span class="stat-label">Inscriptions</span>
            <strong class="stat-value"><?= $totalRegistrations ?></strong>
            <span class="stat-note">tous statuts confondus</span>
        </div>
        <div class="stat-card card">
            <span class="stat-label">Remplissage moyen</span>
            <strong class="stat-value"><?= e(stats_pct($avgFill)) ?></strong>
            <span class="stat-note">places confirmées / capacité</span>
        </div>
    </section>

    <div class="stat-columns">
        <section class="card">
            <h2>Top évènements</h2>
            <p class="muted">Inscriptions actives : à valider, confirmées et en attente.</p>
            <?php if ($topEvents === []): ?>
                <p class="stat-empty">Aucun évènement pour le moment.</p>
            <?php else: ?>
                <ol class="bar-list">
                    <?php foreach ($topEvents as $t): ?>
                        <li>
                            <div class="bar-head">
                                <a href="event.php?id=<?= (int)$t['event_id'] ?>"><?= e($t['title']) ?></a>
                                <span><?= $t['total'] ?></span>
                            </div>
                            <div class="bar"><span style="width: <?= round($t['total'] / $topMax * 100, 1) ?>%"></span></div>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>

        <section class="card">
            <h2>Inscriptions par mois</h2>
            <p class="muted">Selon la date d'inscription.</p>
            <?php if ($byMonth === []): ?>
                <p class="stat-empty">Aucune inscription pour le moment : 0.</p>
            <?php else: ?>
                <ul class="bar-list">
                    <?php foreach ($byMonth as $m): ?>
                        <li>
                            <div class="bar-head">
                                <span><?= e(stats_month($m['month'])) ?></span>
                                <span><?= $m['total'] ?></span>
                            </div>
                            <div class="bar bar--accent"><span style="width: <?= round($m['total'] / $monthMax * 100, 1) ?>%"></span></div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <section class="stat-section">
        <h2>Détail par évènement</h2>
        <?php if ($rows === []): ?>
            <div class="empty-state card">
                <p>Aucun évènement : tous les indicateurs sont à 0.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap card">
                <table class="data-table stat-table">
                    <thead>
                        <tr>
                            <th>Évènement</th>
                            <?php foreach ($statusColumns as $label): ?>
                                <th class="num"><?= e($label) ?></th>
                            <?php endforeach; ?>
                            <th class="num">Total</th>
                            <th>Remplissage</th>
                            <th class="num">Présence</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td data-label="Évènement"><a href="event.php?id=<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a></td>
                                <?php foreach ($statusColumns as $status => $label): ?>
                                    <td class="num" data-label="<?= e($label) ?>"><?= (int)($r['statuses'][$status] ?? 0) ?></td>
                                <?php endforeach; ?>
                                <td class="num" data-label="Total"><strong><?= $r['total'] ?></strong></td>
                                <td data-label="Remplissage">
                                    <div class="fill">
                                        <div class="bar"><span style="width: <?= min(100, max(0, $r['fill'])) ?>%"></span></div>
                                        <span class="fill-text"><?= e(stats_pct($r['fill'])) ?> <small class="muted">(<?= $r['confirmed'] ?>/<?= $r['capacity'] ?>)</small></span>
                                    </div>
                                </td>
                                <td class="num" data-label="Présence"><?= e(stats_pct($r['attendance'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="muted stat-footnote">Présence = présents / inscriptions confirmées. Un évènement sans inscription confirmée affiche 0 %.</p>
        <?php endif; ?>
    </section>
</main>
<?php require __DIR__ . '/../includes/footer.php'; ?>
