<?php

declare(strict_types=1);

/** Libellés français pour les dates (pas de dépendance à l'extension intl). */
const FR_MONTHS_SHORT = [1 => 'janv.', 2 => 'févr.', 3 => 'mars', 4 => 'avr.', 5 => 'mai', 6 => 'juin',
    7 => 'juil.', 8 => 'août', 9 => 'sept.', 10 => 'oct.', 11 => 'nov.', 12 => 'déc.'];
const FR_MONTHS_LONG = [1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril', 5 => 'mai', 6 => 'juin',
    7 => 'juillet', 8 => 'août', 9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre'];
const FR_DAYS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];

/** Découpe une date AAAA-MM-JJ en éléments d'affichage en français. */
function fr_date_parts(string $date): array
{
    $d = DateTimeImmutable::createFromFormat('Y-m-d', $date);
    if ($d === false) {
        return ['day' => '--', 'month' => '', 'long' => $date];
    }
    $month = (int)$d->format('n');
    return [
        'day'   => $d->format('d'),
        'month' => FR_MONTHS_SHORT[$month],
        'long'  => ucfirst(FR_DAYS[(int)$d->format('N')]) . ' ' . (int)$d->format('j') . ' ' . FR_MONTHS_LONG[$month] . ' ' . $d->format('Y'),
    ];
}

/** Vrai si l'évènement a déjà commencé. */
function event_is_past(array $ev): bool
{
    $start = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $ev['event_date'] . ' ' . $ev['event_time']);
    return $start !== false && $start < new DateTimeImmutable('now');
}

/** Affiche une carte d'évènement (photo, date, lieu, places et bouton d'action). */
function render_event_card(array $ev, int $index = 0): void
{
    $parts = fr_date_parts((string)$ev['event_date']);
    $time = substr((string)$ev['event_time'], 0, 5);
    $past = event_is_past($ev);
    $desc = (string)($ev['description'] ?? '');
    $excerpt = mb_strlen($desc) > 120 ? mb_substr($desc, 0, 120) . '…' : $desc;
    $title = (string)$ev['title'];
    ?>
    <article class="event-card<?= $past ? ' is-past' : '' ?>" style="--i: <?= $index ?>">
        <div class="event-card-media">
            <img src="<?= e(event_cover_url($ev)) ?>" alt="Visuel de l'évènement : <?= e($title) ?>"
                 width="1600" height="900" loading="lazy" decoding="async">
            <span class="event-card-date" aria-hidden="true">
                <span class="event-card-date-day"><?= e($parts['day']) ?></span>
                <span class="event-card-date-month"><?= e($parts['month']) ?></span>
            </span>
            <?php if ($past): ?><span class="event-card-status">Passé</span><?php endif; ?>
        </div>
        <div class="event-card-body">
            <h3 class="event-card-title"><?= e($title) ?></h3>
            <?php if ($excerpt !== ''): ?><p class="event-card-text"><?= e($excerpt) ?></p><?php endif; ?>
            <ul class="event-card-meta">
                <li><?= e($parts['long']) ?> · <?= e($time) ?></li>
                <?php if (!empty($ev['venue_name'])): ?><li><?= e($ev['venue_name']) ?></li><?php endif; ?>
                <?php if (isset($ev['max_capacity'])): ?><li><?= (int)$ev['max_capacity'] ?> places</li><?php endif; ?>
            </ul>
            <div class="event-card-footer">
                <a class="btn btn--primary btn--block" href="event.php?id=<?= (int)$ev['id'] ?>">
                    Voir les détails
                </a>
            </div>
        </div>
    </article>
    <?php
}
