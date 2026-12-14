<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/listings/views.php';
listing_start('/ajax/search.php');

try {
    $filters = listing_filters($_GET);
    $items = search_listings(localmarket_db(), $filters);
} catch (InvalidArgumentException $error) {
    listing_error(400, 'Tarkista hakuehdot ja hintaväli.', true);
}

echo json_encode(['ok' => true, 'items' => $items], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
