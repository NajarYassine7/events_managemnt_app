<?php

declare(strict_types=1);

require_once __DIR__ . '/uploads.php';

/**
 * Couvertures illustrées (SVG) générées localement, sans téléchargement ni droits d'auteur.
 * Chaque évènement reçoit une illustration choisie selon sa catégorie (déduite du titre et de la description).
 */

/** Dossier des couvertures générées, relatif à public/. */
const COVER_DIR = 'images/covers';

/** Catégorie d'un évènement d'après ses mots-clés (français et anglais). */
function event_cover_category(string $title, string $description = ''): string
{
    $text = mb_strtolower($title . ' ' . $description);
    $rules = [
        'security'  => ['cyber', 'sécurité', 'securite', 'hack', 'pentest', 'phishing', 'malware', 'réseau', 'reseau'],
        'code'      => ['php', 'mysql', 'sql', 'atelier', 'code', 'programm', 'développement', 'developpement',
                        'web', 'python', 'java', 'logiciel', 'hackathon', 'données', 'donnees', 'data', 'cloud'],
        'education' => ['erasmus', 'séminaire', 'seminaire', 'bourse', 'formation', 'cours', 'conférence',
                        'conference', 'académ', 'academ', 'étudiant', 'etudiant', 'examen', 'stage', 'carrière', 'career'],
        'campus'    => ['portes ouvertes', 'journée', 'journee', 'campus', 'rentrée', 'rentree', 'université',
                        'universite', 'visite'],
        'music'     => ['concert', 'festival', 'musique', 'music', 'jazz', 'orchestre', 'rap'],
        'sport'     => ['sport', 'match', 'tournoi', 'marathon', 'course', 'football', 'basket', 'volley', 'fitness', 'yoga'],
        'art'       => ['exposition', 'art', 'théâtre', 'theatre', 'cinéma', 'cinema', 'photo', 'culture', 'danse', 'film', 'galerie'],
        'business'  => ['entrepreneur', 'startup', 'networking', 'salon', 'emploi', 'recrutement', 'business', 'forum', 'finance'],
    ];
    foreach ($rules as $category => $words) {
        foreach ($words as $word) {
            if (str_contains($text, $word)) {
                return $category;
            }
        }
    }
    return 'general';
}

/** Couleurs de chaque catégorie : deux tons de fond, une couleur d'accent, une couleur secondaire. */
function cover_palette(string $category): array
{
    $palettes = [
        'security'  => ['#0b2545', '#13315c', '#2ee6c5', '#1f7a8c'],
        'code'      => ['#1e1b4b', '#312e81', '#f472b6', '#38bdf8'],
        'education' => ['#0f3d3e', '#1b6b5f', '#f6c445', '#8ad7b5'],
        'campus'    => ['#3b1d5e', '#6a3fa0', '#ffb86b', '#ff7aa2'],
        'music'     => ['#2b0a3d', '#7b2cbf', '#ff7ab6', '#ffd166'],
        'sport'     => ['#0a3d2e', '#11805b', '#ffd23f', '#7ee787'],
        'art'       => ['#3a0d1f', '#9d174d', '#fde68a', '#f9a8d4'],
        'business'  => ['#1c2541', '#1d4e89', '#f4b942', '#5bc0be'],
        'general'   => ['#172a3a', '#2c5f7c', '#f2a65a', '#9ad1d4'],
    ];
    return $palettes[$category] ?? $palettes['general'];
}

/**
 * Motif central de chaque catégorie, dessiné dans un repère 400 × 400
 * puis placé à droite de la couverture.
 */
function cover_motif(string $category, string $accent, string $light): string
{
    $ink = '#0b1b2b';
    $white = '#ffffff';
    switch ($category) {
        case 'security':
            return '
              <path d="M200 40 L330 90 V200 C330 290 270 350 200 378 C130 350 70 290 70 200 V90 Z"
                    fill="rgba(255,255,255,.14)" stroke="' . $white . '" stroke-width="6" stroke-linejoin="round"/>
              <path d="M170 190 V165 a30 30 0 0 1 60 0 V190" fill="none" stroke="' . $white . '" stroke-width="10"/>
              <rect x="150" y="186" width="100" height="90" rx="16" fill="' . $accent . '"/>
              <circle cx="200" cy="225" r="10" fill="' . $ink . '"/>
              <rect x="196" y="225" width="8" height="26" fill="' . $ink . '"/>
              <path d="M24 330 H90 V290 H130" fill="none" stroke="' . $white . '" stroke-opacity=".55" stroke-width="4"/>
              <circle cx="130" cy="290" r="7" fill="' . $accent . '"/>
              <path d="M276 340 H350 V268 H384" fill="none" stroke="' . $white . '" stroke-opacity=".55" stroke-width="4"/>
              <circle cx="384" cy="268" r="7" fill="' . $accent . '"/>';

        case 'code':
            return '
              <rect x="30" y="60" width="330" height="240" rx="18" fill="rgba(255,255,255,.14)" stroke="' . $white . '" stroke-width="5"/>
              <path d="M30 96 V78 a18 18 0 0 1 18-18 H342 a18 18 0 0 1 18 18 V96 Z" fill="rgba(255,255,255,.28)"/>
              <circle cx="58" cy="78" r="6" fill="' . $white . '"/><circle cx="80" cy="78" r="6" fill="' . $white . '"/><circle cx="102" cy="78" r="6" fill="' . $white . '"/>
              <polyline points="112,140 76,180 112,220" fill="none" stroke="' . $accent . '" stroke-width="12" stroke-linecap="round" stroke-linejoin="round"/>
              <polyline points="222,140 258,180 222,220" fill="none" stroke="' . $accent . '" stroke-width="12" stroke-linecap="round" stroke-linejoin="round"/>
              <line x1="190" y1="128" x2="158" y2="232" stroke="' . $white . '" stroke-width="10" stroke-linecap="round"/>
              <ellipse cx="290" cy="300" rx="62" ry="18" fill="rgba(255,255,255,.22)" stroke="' . $white . '" stroke-width="5"/>
              <path d="M228 300 V356 A62 18 0 0 0 352 356 V300" fill="rgba(255,255,255,.14)" stroke="' . $white . '" stroke-width="5"/>
              <path d="M228 330 A62 18 0 0 0 352 330" fill="none" stroke="' . $white . '" stroke-opacity=".7" stroke-width="4"/>';

        case 'education':
            return '
              <circle cx="140" cy="170" r="110" fill="rgba(255,255,255,.14)" stroke="' . $white . '" stroke-width="5"/>
              <ellipse cx="140" cy="170" rx="48" ry="110" fill="none" stroke="' . $white . '" stroke-opacity=".7" stroke-width="4"/>
              <line x1="30" y1="170" x2="250" y2="170" stroke="' . $white . '" stroke-opacity=".7" stroke-width="4"/>
              <path d="M52 112 Q140 140 228 112 M52 228 Q140 200 228 228" fill="none" stroke="' . $white . '" stroke-opacity=".55" stroke-width="3"/>
              <polygon points="300,70 384,104 300,138 216,104" fill="' . $accent . '"/>
              <path d="M252 120 V156 Q300 176 348 156 V120" fill="rgba(255,255,255,.3)" stroke="' . $white . '" stroke-width="4"/>
              <line x1="384" y1="104" x2="384" y2="150" stroke="' . $accent . '" stroke-width="4"/>
              <circle cx="384" cy="156" r="7" fill="' . $accent . '"/>
              <rect x="206" y="300" width="170" height="26" rx="5" fill="' . $accent . '"/>
              <rect x="222" y="262" width="150" height="38" rx="5" fill="' . $white . '" fill-opacity=".9"/>
              <rect x="192" y="326" width="190" height="26" rx="5" fill="rgba(255,255,255,.35)"/>
              <rect x="210" y="352" width="160" height="24" rx="5" fill="' . $accent . '" fill-opacity=".9"/>';

        case 'campus':
            return '
              <polygon points="50,160 200,72 350,160" fill="rgba(255,255,255,.2)" stroke="' . $white . '" stroke-width="5" stroke-linejoin="round"/>
              <rect x="50" y="160" width="300" height="22" fill="' . $white . '" fill-opacity=".9"/>
              <rect x="70" y="182" width="26" height="150" fill="' . $white . '" fill-opacity=".85"/>
              <rect x="128" y="182" width="26" height="150" fill="' . $white . '" fill-opacity=".85"/>
              <rect x="187" y="182" width="26" height="150" fill="' . $white . '" fill-opacity=".85"/>
              <rect x="246" y="182" width="26" height="150" fill="' . $white . '" fill-opacity=".85"/>
              <rect x="304" y="182" width="26" height="150" fill="' . $white . '" fill-opacity=".85"/>
              <rect x="30" y="332" width="340" height="18" fill="' . $white . '" fill-opacity=".6"/>
              <rect x="16" y="350" width="368" height="16" fill="' . $white . '" fill-opacity=".4"/>
              <line x1="200" y1="72" x2="200" y2="14" stroke="' . $white . '" stroke-width="4"/>
              <polygon points="200,14 246,28 200,42" fill="' . $accent . '"/>
              <circle cx="330" cy="50" r="28" fill="' . $accent . '"/>';

        case 'music':
            $bars = '';
            for ($i = 0; $i < 12; $i++) {
                $h = 24 + (int)round(abs(sin($i * 0.8)) * 70);
                $bars .= '<rect x="' . (40 + $i * 28) . '" y="' . (360 - $h) . '" width="14" height="' . $h
                    . '" rx="7" fill="' . $white . '" fill-opacity="' . ($i % 3 === 0 ? '.9' : '.45') . '"/>';
            }
            return '
              <ellipse cx="150" cy="300" rx="36" ry="27" fill="' . $white . '" transform="rotate(-20 150 300)"/>
              <rect x="178" y="110" width="11" height="190" fill="' . $white . '"/>
              <ellipse cx="262" cy="250" rx="36" ry="27" fill="' . $accent . '" transform="rotate(-20 262 250)"/>
              <rect x="290" y="80" width="11" height="180" fill="' . $accent . '"/>
              <path d="M189 110 L301 80 L301 106 L189 136 Z" fill="' . $white . '"/>' . $bars;

        case 'sport':
            return '
              <circle cx="200" cy="200" r="130" fill="' . $white . '" fill-opacity=".94"/>
              <polygon points="200,130 262,176 238,250 162,250 138,176" fill="' . $accent . '"/>
              <path d="M200 130 L200 70 M262 176 L322 150 M238 250 L272 316 M162 250 L128 316 M138 176 L78 150"
                    stroke="' . $ink . '" stroke-width="6" fill="none" stroke-linecap="round"/>
              <line x1="20" y1="170" x2="54" y2="170" stroke="' . $white . '" stroke-width="6" stroke-linecap="round" stroke-opacity=".6"/>
              <line x1="30" y1="210" x2="64" y2="210" stroke="' . $white . '" stroke-width="6" stroke-linecap="round" stroke-opacity=".4"/>
              <ellipse cx="200" cy="362" rx="120" ry="16" fill="#000" fill-opacity=".22"/>';

        case 'art':
            return '
              <rect x="50" y="60" width="300" height="250" rx="10" fill="' . $white . '" fill-opacity=".94" transform="rotate(-4 200 185)"/>
              <path d="M82 250 C122 150 170 320 230 200 S300 130 322 170" fill="none" stroke="' . $accent . '" stroke-width="14" stroke-linecap="round" transform="rotate(-4 200 185)"/>
              <path d="M92 120 C150 92 200 150 262 110" fill="none" stroke="' . $light . '" stroke-width="10" stroke-linecap="round" transform="rotate(-4 200 185)"/>
              <line x1="300" y1="350" x2="380" y2="270" stroke="' . $white . '" stroke-width="16" stroke-linecap="round"/>
              <circle cx="122" cy="352" r="15" fill="' . $accent . '"/>
              <circle cx="170" cy="358" r="15" fill="' . $white . '"/>
              <circle cx="218" cy="352" r="15" fill="' . $light . '"/>';

        case 'business':
            $heights = [70, 110, 90, 160, 220];
            $bars = '';
            foreach ($heights as $i => $h) {
                $fill = $i === 4 ? $accent : $white;
                $bars .= '<rect x="' . (40 + $i * 60) . '" y="' . (340 - $h) . '" width="42" height="' . $h
                    . '" rx="8" fill="' . $fill . '" fill-opacity="' . ($i === 4 ? '1' : '.35') . '"/>';
            }
            return $bars . '
              <polyline points="62,250 142,200 212,225 290,140 352,95" fill="none" stroke="' . $white . '" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/>
              <polygon points="372,74 380,112 344,104" fill="' . $white . '"/>
              <circle cx="350" cy="320" r="40" fill="' . $accent . '"/>
              <circle cx="350" cy="320" r="28" fill="none" stroke="' . $white . '" stroke-width="4" stroke-opacity=".7"/>';

        default:
            return '
              <circle cx="200" cy="200" r="180" fill="none" stroke="' . $white . '" stroke-opacity=".25" stroke-width="3"/>
              <circle cx="200" cy="200" r="130" fill="none" stroke="' . $white . '" stroke-opacity=".35" stroke-width="3"/>
              <circle cx="200" cy="200" r="80" fill="none" stroke="' . $white . '" stroke-opacity=".5" stroke-width="3"/>
              <rect x="110" y="110" width="180" height="170" rx="18" fill="' . $white . '" fill-opacity=".95"/>
              <rect x="110" y="110" width="180" height="46" rx="18" fill="' . $accent . '"/>
              <rect x="150" y="96" width="9" height="30" rx="4" fill="' . $white . '"/>
              <rect x="241" y="96" width="9" height="30" rx="4" fill="' . $white . '"/>
              <polyline points="162,240 190,268 240,212" fill="none" stroke="' . $accent . '" stroke-width="13" stroke-linecap="round" stroke-linejoin="round"/>';
    }
}

/** Document SVG complet (1600 × 900) pour une catégorie donnée. */
function event_cover_svg(string $category): string
{
    [$c1, $c2, $accent, $light] = cover_palette($category);
    $motif = cover_motif($category, $accent, $light);
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1600 900" preserveAspectRatio="xMidYMid slice">
  <defs>
    <linearGradient id="bg" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" stop-color="' . $c1 . '"/>
      <stop offset="1" stop-color="' . $c2 . '"/>
    </linearGradient>
    <pattern id="grid" width="48" height="48" patternUnits="userSpaceOnUse">
      <path d="M48 0H0V48" fill="none" stroke="#ffffff" stroke-opacity=".07"/>
    </pattern>
    <radialGradient id="halo" cx=".5" cy=".5" r=".5">
      <stop offset="0" stop-color="' . $accent . '" stop-opacity=".45"/>
      <stop offset="1" stop-color="' . $accent . '" stop-opacity="0"/>
    </radialGradient>
  </defs>
  <rect width="1600" height="900" fill="url(#bg)"/>
  <rect width="1600" height="900" fill="url(#grid)"/>
  <circle cx="1180" cy="430" r="480" fill="url(#halo)"/>
  <circle cx="1450" cy="120" r="220" fill="' . $light . '" fill-opacity=".14"/>
  <circle cx="180" cy="820" r="300" fill="' . $light . '" fill-opacity=".12"/>
  <g transform="translate(980 250) scale(1.5)">' . $motif . '
  </g>
</svg>
';
}

/** Chemin relatif (à public/) de la couverture générée d'un évènement. */
function event_cover_path(int $eventId): string
{
    return COVER_DIR . '/event-' . $eventId . '.svg';
}

/** Écrit la couverture SVG d'un évènement et retourne son chemin relatif à public/. */
function write_event_cover(int $eventId, string $title, string $description = ''): string
{
    $dir = public_dir() . '/' . COVER_DIR;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $category = event_cover_category($title, $description);
    file_put_contents($dir . '/event-' . $eventId . '.svg', event_cover_svg($category));
    return event_cover_path($eventId);
}

/**
 * URL (relative à public/) de l'image d'un évènement :
 * sa photo ou sa couverture, sinon une illustration par défaut.
 */
function event_cover_url(?array $event): string
{
    $path = $event['cover_image'] ?? null;
    if (is_string($path) && $path !== '' && is_file(public_dir() . '/' . $path)) {
        return $path;
    }
    return COVER_DIR . '/default.svg';
}
