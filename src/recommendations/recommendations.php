<?php
declare(strict_types=1);

require_once __DIR__ . '/../listings/views.php';
require_once __DIR__ . '/recommendation_logic.php';

function recommended_listings(PDO $db, int $userId): array
{
    global $diagnostics;
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $until = $now->format('Y-m-d H:i:s.uP');
    $since = $now->modify('-90 days')->format('Y-m-d H:i:s.uP');

    $userCity = diagnostics_query($db, 'SELECT c.latitude, c.longitude
        FROM users u JOIN cities c ON c.id = u.city_id
        WHERE u.id = ?', [$userId])->fetch() ?: null;

    // Past views still count when an item is no longer for sale.
    $views = diagnostics_query($db, 'SELECT v.id AS event_id, v.viewed_at,
            l.id, l.user_id, l.category_id, l.price_cents, l.status, l.created_at, c.latitude, c.longitude
        FROM view_history v
        JOIN listings l ON l.id = v.listing_id
        JOIN cities c ON c.id = l.city_id
        WHERE v.user_id = ? AND v.viewed_at BETWEEN ? AND ?
        ORDER BY v.viewed_at DESC, v.id DESC LIMIT 100', [$userId, $since, $until])->fetchAll();

    $favorites = diagnostics_query($db, "SELECT f.created_at AS favorited_at,
            l.id, l.user_id, l.category_id, l.price_cents, l.status, l.created_at, c.latitude, c.longitude
        FROM favorites f
        JOIN listings l ON l.id = f.listing_id
        JOIN cities c ON c.id = l.city_id
        WHERE f.user_id = ? AND f.created_at <= ? AND l.status = 'active'
        ORDER BY f.created_at DESC, l.id ASC LIMIT 100", [$userId, $until])->fetchAll();

    $candidates = diagnostics_query($db, "SELECT l.id, l.user_id, l.title, l.category_id,
            l.price_cents, l.status, l.created_at, c.latitude, c.longitude, c.name AS city, k.name AS category
        FROM listings l
        JOIN cities c ON c.id = l.city_id
        JOIN categories k ON k.id = l.category_id
        WHERE l.status = 'active' AND l.user_id <> ?", [$userId])->fetchAll();

    $start = hrtime(true);
    $ranked = rank_recommendations($candidates, $views, $favorites, $userId, $userCity, $now);
    $elapsed = hrtime(true) - $start;
    if (isset($diagnostics)) {
        $diagnostics['candidate_count'] = count($candidates);
        $diagnostics['compute_elapsed_ms'] = $elapsed / 1e6;
    }

    $items = [];
    foreach ($ranked as $row) {
        $items[] = [
            'id' => $row['id'],
            'title' => $row['title'],
            'price_cents' => $row['price_cents'],
            'category' => $row['category'],
            'city' => $row['city'],
        ];
    }
    return $items;
}
