<?php
declare(strict_types=1);

require_once __DIR__ . '/../listings/views.php';

function own_start(string $route, string $method): array
{
    header('Cache-Control: no-store');
    header('Content-Type: text/html; charset=utf-8');
    set_exception_handler(static function (Throwable $error): void {
        error_log('Own listing request failed');
        listing_error(500, 'Palvelu ei ole käytettävissä. Yritä myöhemmin uudelleen.');
    });
    diagnostics_start($route);
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        header('Allow: ' . $method);
        listing_error(405, 'Pyyntötapa ei ole sallittu.');
    }

    auth_start_session();
    $userId = auth_user_id();
    if ($userId === null) {
        listing_error(401, 'Kirjaudu sisään hallitaksesi ilmoituksiasi.');
    }
    if ($method === 'POST' && !auth_csrf_valid($_SESSION, $_POST['csrf_token'] ?? null)) {
        listing_error(403, 'Lomake ei ole enää voimassa. Avaa se uudelleen.');
    }
    $token = auth_csrf_token($_SESSION);
    session_write_close();
    return [$userId, $token];
}

function own_id(mixed $value): int
{
    if (!is_string($value) || !ctype_digit($value)
        || !filter_var(ltrim($value, '0'), FILTER_VALIDATE_INT)) {
        listing_error(400, 'Virheellinen tunniste.');
    }
    return (int) $value;
}

function own_active_listing(PDO $db, int $userId, int $id): array
{
    $listing = diagnostics_query($db,
        'SELECT * FROM listings WHERE id = ? AND user_id = ?', [$id, $userId])->fetch();
    if (!$listing) {
        listing_error(404, 'Ilmoitusta ei löytynyt.');
    }
    if ($listing['status'] !== 'active') {
        listing_error(409, 'Ilmoitus on jo suljettu.');
    }
    return $listing;
}

function own_price_cents(string $price): int
{
    if (!preg_match('/\A([0-9]+)(?:[,.]([0-9]{1,2}))?\z/', $price, $parts)) {
        listing_error(400, 'Kirjoita hinta euroina, esimerkiksi 12,50.');
    }
    $cents = (int) ($parts[1] . str_pad($parts[2] ?? '', 2, '0'));
    if ($cents > 100000000) {
        listing_error(400, 'Hinta saa olla enintään 1 000 000 euroa.');
    }
    return $cents;
}

function own_saved(PDOStatement $statement): never
{
    if ($statement->rowCount() !== 1) {
        listing_error(409, 'Ilmoitusta ei voitu enää muuttaa.');
    }
    header('Location: /my-listings.php', true, 303);
    exit;
}
