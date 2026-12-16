<?php
declare(strict_types=1);

require_once __DIR__ . '/listings.php';
require_once __DIR__ . '/../auth/session.php';

const LISTING_CONDITIONS = [
    'poor' => 'Huono', 'fair' => 'Tyydyttävä', 'good' => 'Hyvä', 'excellent' => 'Erinomainen',
];

function listing_start(string $route): ?int
{
    $json = str_starts_with($route, '/ajax/');
    set_exception_handler(static function (Throwable $error) use ($json): void {
        error_log('Listing request failed');
        listing_error(500, 'Palvelu ei ole käytettävissä. Yritä hetken kuluttua uudelleen.', $json);
    });
    diagnostics_start($route);
    auth_start_session();
    $userId = auth_user_id();
    session_write_close();
    header('Cache-Control: no-store');
    header($json ? 'Content-Type: application/json; charset=utf-8' : 'Content-Type: text/html; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        header('Allow: GET');
        listing_error(405, 'Pyyntötapa ei ole sallittu.', $json);
    }
    return $userId;
}

function listing_error(int $status, string $message, bool $json = false): never
{
    http_response_code($status);
    if ($json) {
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    } else {
        listing_header('Ilmoitukset', null);
        ?>
        <h1><?= listing_escape($message) ?></h1>
        <a href="/index.php">Palaa ilmoituksiin</a>
        </main></body></html>
        <?php
    }
    exit;
}

function listing_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function listing_header(string $title, ?int $userId, bool $own = false): void
{
    ?>
<!doctype html>
<html lang="fi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= listing_escape($title) ?> | LocalMarket</title>
    <link rel="stylesheet" href="/assets/listings.css">
    <?php if ($own): ?>
        <link rel="stylesheet" href="/assets/own-listings.css">
    <?php endif ?>
    <link rel="icon" href="data:,">
</head>
<body>
<header>
    <nav aria-label="Päävalikko">
        <a class="brand" href="/index.php">
            <svg aria-hidden="true" width="38" height="38" viewBox="0 0 40 40" fill="none">
                <path d="M6 17v18h28V17M23 35V23h6v12M11 23h7v6h-7z" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round"/>
                <path d="M6 5h28l4 10a6 6 0 0 1-12 0 6 6 0 0 1-12 0 6 6 0 0 1-12 0z" fill="#ffb05b" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round"/>
            </svg>
            LocalMarket
        </a>
        <?php if ($userId === null): ?>
            <a href="/login.php">Kirjaudu sisään</a>
        <?php else: ?>
            <a href="/profile.php">Oma profiili</a>
            <div class="listing-links">
                <a href="/my-listings.php">Omat ilmoitukset</a>
                <a href="/favorites.php">Suosikit</a>
                <a href="/recommendations.php">Suositukset</a>
            </div>
        <?php endif ?>
    </nav>
</header>
<main>
    <?php
}
