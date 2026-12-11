<?php

declare(strict_types=1);

/**
 * Gestion sécurisée des photos de couverture des évènements.
 * - Le type réel du fichier est vérifié côté serveur (finfo + getimagesize), jamais l'extension.
 * - Les fichiers reçoivent un nom aléatoire : aucun nom d'origine n'est utilisé.
 * - Seuls les chemins du dossier des photos peuvent être supprimés.
 */

const EVENT_IMAGE_MAX_BYTES = 5 * 1024 * 1024;   // 5 Mo
const EVENT_IMAGE_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];
/** Dossier des photos envoyées par les organisateurs, relatif à public/. */
const EVENT_UPLOAD_DIR = 'uploads/events';

/** Chemin absolu du dossier public/. */
function public_dir(): string
{
    return realpath(__DIR__ . '/../public') ?: __DIR__ . '/../public';
}

/**
 * Vérifie une photo envoyée par le formulaire, SANS la stocker.
 * Retourne null si la photo est valide, sinon le message d'erreur à afficher.
 */
function validate_event_image(array $file): ?string
{
    $code = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($code === UPLOAD_ERR_NO_FILE) {
        return 'Veuillez choisir une photo de couverture.';
    }
    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
        return 'La photo dépasse la taille maximale autorisée (5 Mo).';
    }
    if ($code !== UPLOAD_ERR_OK) {
        return "L'envoi de la photo a échoué. Réessayez.";
    }

    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return "Fichier d'envoi invalide.";
    }

    $size = filesize($tmp);
    if ($size === false || $size === 0 || $size > EVENT_IMAGE_MAX_BYTES) {
        return 'La photo doit faire moins de 5 Mo.';
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!is_string($mime) || !isset(EVENT_IMAGE_TYPES[$mime])) {
        return 'Format non accepté : JPG, PNG ou WEBP uniquement.';
    }

    // Le contenu doit être réellement une image décodable.
    if (@getimagesize($tmp) === false) {
        return "Le fichier envoyé n'est pas une image valide.";
    }

    return null;
}

/**
 * Enregistre une photo déjà validée par validate_event_image().
 * Retourne le chemin relatif à public/ (ex. "uploads/events/3f9a....jpg"), ou null en cas d'échec.
 */
function store_event_image(array $file): ?string
{
    if (validate_event_image($file) !== null) {
        return null;
    }

    $dir = public_dir() . '/' . EVENT_UPLOAD_DIR;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return null;
    }
    ensure_upload_guard($dir);

    // Le type est re-détecté pour choisir l'extension (déjà validé ci-dessus).
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']);
    $name = bin2hex(random_bytes(16)) . '.' . EVENT_IMAGE_TYPES[(string)$mime];

    if (!move_uploaded_file((string)$file['tmp_name'], $dir . '/' . $name)) {
        return null;
    }
    return EVENT_UPLOAD_DIR . '/' . $name;
}

/** Empêche l'exécution de scripts depuis le dossier des photos (Apache). */
function ensure_upload_guard(string $dir): void
{
    $htaccess = $dir . '/.htaccess';
    if (!is_file($htaccess)) {
        file_put_contents($htaccess,
            "Options -Indexes -ExecCGI\n"
            . "<FilesMatch \"\\.(php|phtml|phar|pl|py|cgi|sh)$\">\n"
            . "    Require all denied\n"
            . "</FilesMatch>\n"
        );
    }
}

/**
 * Supprime une photo du disque. Ignore tout chemin qui ne correspond pas
 * strictement à un fichier du dossier des photos (protection contre le path traversal).
 */
function delete_event_image(?string $path): void
{
    if ($path === null || $path === '') {
        return;
    }
    if (!preg_match('#^(uploads/events|images/covers)/[A-Za-z0-9._-]+\.(jpe?g|png|webp|svg)$#', $path)) {
        return;
    }
    $file = public_dir() . '/' . $path;
    $real = realpath($file);
    $base = realpath(public_dir() . '/' . dirname($path));
    if ($real === false || $base === false || dirname($real) !== $base) {
        return;
    }
    if (is_file($real)) {
        @unlink($real);
    }
}
