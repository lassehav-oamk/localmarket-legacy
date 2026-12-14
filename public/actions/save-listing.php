<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/listing_write/own.php';
[$userId] = own_start('/actions/save-listing.php', 'POST');
$db = localmarket_db();
$id = isset($_POST['id']) ? own_id($_POST['id']) : null;
if ($id !== null) {
    own_active_listing($db, $userId, $id);
}

$title = $_POST['title'] ?? '';
$description = $_POST['description'] ?? '';
$price = $_POST['price'] ?? '';
$condition = $_POST['condition'] ?? '';
foreach ([$title, $description, $price, $condition] as $value) {
    if (!is_string($value) || str_contains($value, "\0") || !mb_check_encoding($value, 'UTF-8')) {
        listing_error(400, 'Tarkista ilmoituksen tiedot.');
    }
}
$title = preg_replace('/\A\s+|(?<!\s)\s+\z/u', '', $title);
if ($title === null || $title === '' || mb_strlen($title) > 120) {
    listing_error(400, 'Otsikossa tulee olla 1–120 merkkiä.');
}
$description = str_replace(["\r\n", "\r"], "\n", $description);
if (mb_strlen($description) > 4000) {
    listing_error(400, 'Kuvauksessa saa olla enintään 4 000 merkkiä.');
}
if (!isset(LISTING_CONDITIONS[$condition])) {
    listing_error(400, 'Valitse tuotteen kunto.');
}
$cents = own_price_cents($price);
$category = own_id($_POST['category_id'] ?? null);
$city = own_id($_POST['city_id'] ?? null);
if (!diagnostics_query($db, 'SELECT 1 FROM categories WHERE id = ?', [$category])->fetchColumn()
    || !diagnostics_query($db, 'SELECT 1 FROM cities WHERE id = ?', [$city])->fetchColumn()) {
    listing_error(400, 'Tarkista kategoria ja kaupunki.');
}

if ($id === null) {
    $statement = diagnostics_query($db, "INSERT INTO listings
        (title, description, price_cents, category_id, city_id, condition, user_id, status, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'active', now(), now())",
        [$title, $description, $cents, $category, $city, $condition, $userId]);
} else {
    $statement = diagnostics_query($db, "UPDATE listings SET title = ?, description = ?, price_cents = ?,
        category_id = ?, city_id = ?, condition = ?, updated_at = now()
        WHERE id = ? AND user_id = ? AND status = 'active'",
        [$title, $description, $cents, $category, $city, $condition, $id, $userId]);
}
own_saved($statement);
