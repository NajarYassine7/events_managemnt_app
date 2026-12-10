<?php

declare(strict_types=1);

/**
 * Registration box, required by public/event.php (B's page, guarded by is_file()).
 * Needs $event in scope: the row returned by Event::findById().
 * Variables are prefixed with $rb so they never clash with event.php's own.
 */
require_once __DIR__ . '/../models/Registration.php';

$rbUser = current_user();
if ($rbUser !== null && isset($event['id'])):
    $rbEventId = (int)$event['id'];
    $rbReg     = Registration::findByUserAndEvent((int)$rbUser['id'], $rbEventId);
    $rbStatus  = $rbReg['status'] ?? null;
    $rbPast    = Registration::eventIsPast($rbEventId);
    $rbTaken   = Registration::seatsTaken($rbEventId);
    $rbMax     = (int)$event['max_capacity'];
    $rbLeft    = max(0, $rbMax - $rbTaken);
    $rbWaiting = Registration::waitlistCount($rbEventId);
    $rbFull    = $rbTaken >= $rbMax || $rbWaiting > 0;
    $rbPosition = $rbStatus === 'waitlisted' && $rbReg !== null
        ? Registration::waitlistPosition((int)$rbReg['id'])
        : null;
?>
    <section class="card registration-box">
        <h2>Inscription</h2>
        <p><strong>Places :</strong> <?= $rbTaken ?> / <?= $rbMax ?> réservées (<?= $rbLeft ?> restante(s))</p>

        <?php if ($rbStatus !== null && $rbStatus !== 'cancelled'): ?>
            <p>
                Votre statut :
                <span class="badge badge-<?= e($rbStatus) ?>"><?= e(Registration::statusLabel($rbStatus)) ?></span>
            </p>

            <?php if ($rbPosition !== null): ?>
                <p>Position dans la liste d'attente : <strong><?= $rbPosition ?></strong>.</p>
            <?php endif; ?>

            <?php if ($rbStatus === 'rejected'): ?>
                <p>Votre inscription a été refusée par l'organisateur.</p>
            <?php elseif (Registration::canCancel($rbStatus, $rbPast)): ?>
                <form method="post" action="event_register.php"
                    onsubmit="return confirm('Annuler votre inscription ?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="cancel">
                    <input type="hidden" name="registration_id" value="<?= (int)$rbReg['id'] ?>">
                    <input type="hidden" name="return" value="event">
                    <button type="submit" class="btn btn--danger-outline">Annuler mon inscription</button>
                </form>
            <?php endif; ?>

        <?php else: ?>
            <?php if ($rbStatus === 'cancelled'): ?>
                <p>Vous avez annulé votre inscription.</p>
            <?php endif; ?>

            <?php if ($rbPast): ?>
                <p>Cet événement est passé : les inscriptions sont fermées.</p>
            <?php elseif ($rbFull): ?>
                <?php if ($rbLeft > 0): ?>
                    <p>Des personnes sont déjà en liste d'attente : les nouvelles inscriptions passent après elles.</p>
                <?php else: ?>
                    <p>Cet événement est complet.</p>
                <?php endif; ?>
                <form method="post" action="event_register.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="register">
                    <input type="hidden" name="event_id" value="<?= $rbEventId ?>">
                    <button type="submit" class="btn btn--primary">Rejoindre la liste d'attente</button>
                </form>
            <?php else: ?>
                <form method="post" action="event_register.php">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="register">
                    <input type="hidden" name="event_id" value="<?= $rbEventId ?>">
                    <button type="submit" class="btn btn--primary">S'inscrire</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>