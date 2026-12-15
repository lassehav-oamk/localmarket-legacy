<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/recommendations/recommendations.php';
$userId = listing_start('/ajax/recommendations.php');
if ($userId === null) {
    listing_error(401, 'Kirjaudu sisään nähdäksesi suositukset.', true);
}
$items = recommended_listings(localmarket_db(), $userId);
echo json_encode(['ok' => true, 'items' => $items], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
