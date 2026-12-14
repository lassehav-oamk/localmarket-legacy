<?php
declare(strict_types=1);

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../diagnostics/diagnostics.php';
require_once __DIR__ . '/../sample_images.php';
require_once __DIR__ . '/search_logic.php';

function listing_filters(array $input): array
{
    $filters = [];
    foreach (['q', 'condition', 'category_id', 'min_price', 'max_price', 'lat', 'lon', 'radius_km'] as $name) {
        $value = $input[$name] ?? '';
        if ($value === '') {
            continue;
        }
        if (!is_string($value) || str_contains($value, "\0") || !mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException();
        }
        if (in_array($name, ['category_id', 'min_price', 'max_price'], true)) {
            if (!ctype_digit($value)) {
                throw new InvalidArgumentException();
            }
            $value = filter_var(ltrim($value, '0') ?: '0', FILTER_VALIDATE_INT);
            if ($value === false || ($name !== 'category_id' && $value > 100000000)) {
                throw new InvalidArgumentException();
            }
        } elseif (in_array($name, ['lat', 'lon', 'radius_km'], true)) {
            if (!is_numeric($value)) {
                throw new InvalidArgumentException();
            }
            $value = (float) $value;
        }
        $filters[$name] = $value;
    }
    return $filters;
}

function listing_photo(PDO $db, int $id): string
{
    $key = diagnostics_query($db,
        'SELECT relative_key FROM images WHERE listing_id = ? ORDER BY position LIMIT 1', [$id])->fetchColumn();
    if (is_string($key) && preg_match('~\Aassets/sample-images/[a-z-]+\.png\z~', $key)
        && is_file(__DIR__ . '/../../public/' . $key)) {
        return '/' . $key;
    }
    return localmarket_sample_image($id);
}

function listing_preview(string $photo, int $size): string
{
    return '/assets/previews/' . basename($photo, '.png') . '-' . $size . '.jpg';
}

function search_listings(PDO $db, array $filters): array
{
    global $diagnostics;
    $rows = diagnostics_query($db, "SELECT l.id, l.title, l.description, l.price_cents, l.category_id,
            c.name AS category, city.name AS city, l.condition, l.created_at, city.latitude, city.longitude
        FROM listings l
        JOIN categories c ON c.id = l.category_id
        JOIN cities city ON city.id = l.city_id
        WHERE l.status = 'active'")->fetchAll();

    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $start = hrtime(true);
    $matches = rank_search_candidates($rows, $filters, $now);
    if (isset($diagnostics)) {
        $diagnostics['compute_elapsed_ms'] = (hrtime(true) - $start) / 1e6;
        $diagnostics['candidate_count'] = count($rows);
    }

    $items = [];
    foreach ($matches as $row) {
        unset($row['latitude'], $row['longitude']);
        $row['created_at'] = gmdate('c', strtotime($row['created_at']));
        $row['thumbnail'] = listing_preview(listing_photo($db, $row['id']), 200);
        $items[] = $row;
    }
    return $items;
}
