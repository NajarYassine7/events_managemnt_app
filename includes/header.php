<?php
$navUser = current_user();
$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');

$roleLabels = [
    'admin'       => 'Admin',
    'organizer'   => 'Organisateur',
    'participant' => 'Participant',
];
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle ?? 'Gestion des évènements') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,700;12..96,800&family=Source+Sans+3:wght@400;600;700&display=swap">
    <script>document.documentElement.style.setProperty('--bg-delay', (-(Date.now() / 1000) % 36).toFixed(2) + 's');</script>
    <link rel="stylesheet" href="css/style.css">
    <script src="js/app.js" defer></script>
    <script src="js/background.js" defer></script>
</head>

<body>
    <a class="skip-link" href="#contenu">Aller au contenu</a>
    <header class="navbar">
        <div class="nav-container">
            <a class="brand" href="index.php">
                <span class="brand-icon" aria-hidden="true">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                        <line x1="16" y1="2" x2="16" y2="6"></line>
                        <line x1="8" y1="2" x2="8" y2="6"></line>
                        <line x1="3" y1="10" x2="21" y2="10"></line>
                    </svg>
                </span>
                <span>EventHub</span>
            </a>

            <button class="nav-toggle" type="button" id="navToggle" aria-label="Ouvrir le menu" aria-expanded="false">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="3" y1="6" x2="21" y2="6"></line>
                    <line x1="3" y1="12" x2="21" y2="12"></line>
                    <line x1="3" y1="18" x2="21" y2="18"></line>
                </svg>
            </button>

            <div class="nav-collapse" id="navCollapse">
                <nav class="nav-menu" aria-label="Navigation principale">
                    <a class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>" href="index.php" <?= $currentPage === 'index.php' ? 'aria-current="page"' : '' ?>>Accueil</a>
                    <a class="nav-link <?= in_array($currentPage, ['events.php', 'event.php', 'event_edit.php'], true) ? 'active' : '' ?>" href="events.php">Évènements</a>

                    <?php if ($navUser): ?>
                        <a class="nav-link <?= $currentPage === 'my_registrations.php' ? 'active' : '' ?>" href="my_registrations.php">Mes inscriptions</a>
                        <a class="nav-link <?= $currentPage === 'my_attendance.php' ? 'active' : '' ?>" href="my_attendance.php">Mon historique</a>
                    <?php endif; ?>

                    <?php if ($navUser && in_array($navUser['role'], ['organizer', 'admin'], true)): ?>
                        <a class="nav-link <?= in_array($currentPage, ['my_events.php', 'event_attendance.php', 'event_registrations.php'], true) ? 'active' : '' ?>" href="my_events.php">Mes évènements</a>
                        <a class="btn btn--primary btn--sm nav-cta" href="event_create.php" aria-label="Créer un évènement">+ Créer<span class="nav-cta-long"> un évènement</span></a>
                    <?php endif; ?>

                    <?php if ($navUser && $navUser['role'] === 'admin'): ?>
                        <a class="nav-link <?= $currentPage === 'admin_users.php' ? 'active' : '' ?>" href="admin_users.php">Utilisateurs</a>
                        <a class="nav-link <?= $currentPage === 'venues.php' ? 'active' : '' ?>" href="venues.php">Lieux</a>
                        <a class="nav-link <?= $currentPage === 'stats.php' ? 'active' : '' ?>" href="stats.php" <?= $currentPage === 'stats.php' ? 'aria-current="page"' : '' ?>>Statistiques</a>
                    <?php endif; ?>
                </nav>

                <div class="nav-actions">
                    <?php if ($navUser): ?>
                        <?php
                        $role = $navUser['role'] ?? 'participant';
                        $roleLabel = $roleLabels[$role] ?? $role;
                        ?>
                        <a class="user-pill<?= $currentPage === 'profile.php' ? ' is-active' : '' ?>" href="profile.php"
                           aria-label="Mon profil : <?= e($navUser['name']) ?>" title="Mon profil">
                            <span class="user-pill-name"><?= e($navUser['name']) ?></span>
                            <span class="role-badge role-<?= e($role) ?>"><?= e($roleLabel) ?></span>
                        </a>
                        <form method="post" action="logout.php" class="inline">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn--ghost btn--sm">Déconnexion</button>
                        </form>
                    <?php else: ?>
                        <a class="btn btn--outline btn--sm" href="login.php">Connexion</a>
                        <a class="btn btn--primary btn--sm" href="register.php">Inscription</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </header>

    <div class="main-content" id="contenu">
        <?php $flashes = flash_get(); ?>
        <?php if (!empty($flashes)): ?>
            <div class="flash-container">
                <?php foreach ($flashes as $f): ?>
                    <div class="flash flash-<?= e($f['type']) ?>" role="alert">
                        <span><?= e($f['msg']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>