<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/activity/favorites.php';
$userId = listing_start('/ajax/favorites.php');
if ($userId === null) {
    listing_error(401, 'Kirjaudu sisään nähdäksesi suosikkisi.', true);
}
$items = favorite_listings(localmarket_db(), $userId);
echo json_encode(['ok' => true, 'items' => $items], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
