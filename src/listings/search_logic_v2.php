<?php
declare(strict_types=1);

/** Rank trusted listing rows using the supplied search filters and reference time. */
function rank_search_candidates(array $candidates, array $filters, DateTimeImmutable $now): array
{
    $query = $filters['q'] ?? '';
    if (!is_string($query)) {
        throw new InvalidArgumentException('Invalid query');
    }
    $query = mb_convert_case($query, MB_CASE_FOLD, 'UTF-8');
    $tokens = preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY);
    if ($tokens === false) {
        throw new InvalidArgumentException('Invalid query encoding');
    }

    foreach (['category_id', 'min_price', 'max_price'] as $name) {
        $value = $filters[$name] ?? null;
        if ($value !== null && (!is_int($value) || $value < ($name === 'category_id' ? 1 : 0))) {
            throw new InvalidArgumentException('Invalid ' . $name);
        }
    }
    $min = $filters['min_price'] ?? null;
    $max = $filters['max_price'] ?? null;
    if ($min !== null && $max !== null && $min > $max) {
        throw new InvalidArgumentException('Invalid price range');
    }
    $conditions = ['poor' => 0.25, 'fair' => 0.5, 'good' => 0.75, 'excellent' => 1.0];
    $condition = $filters['condition'] ?? null;
    if ($condition !== null && (!is_string($condition) || !array_key_exists($condition, $conditions))) {
        throw new InvalidArgumentException('Invalid condition');
    }

    $location = [];
    foreach (['lat', 'lon', 'radius_km'] as $name) {
        $value = $filters[$name] ?? null;
        if ($value !== null) {
            if ((!is_int($value) && !is_float($value)) || !is_finite((float) $value)) {
                throw new InvalidArgumentException('Invalid location');
            }
            $location[$name] = (float) $value;
        }
    }
    if (count($location) !== 0 && count($location) !== 3) {
        throw new InvalidArgumentException('Incomplete location');
    }
    if ($location && (abs($location['lat']) > 90 || abs($location['lon']) > 180 || $location['radius_km'] < 0 || $location['radius_km'] > 1000)) {
        throw new InvalidArgumentException('Invalid location');
    }

    $ranked = [];
    foreach ($candidates as $candidate) {
        if (($filters['category_id'] ?? null) !== null && $candidate['category_id'] !== $filters['category_id']) continue;
        if ($min !== null && $candidate['price_cents'] < $min) continue;
        if ($max !== null && $candidate['price_cents'] > $max) continue;
        if ($condition !== null && $candidate['condition'] !== $condition) continue;

        $title = mb_convert_case($candidate['title'], MB_CASE_FOLD, 'UTF-8');
        $description = mb_convert_case($candidate['description'], MB_CASE_FOLD, 'UTF-8');
        $titleMatches = 0;
        foreach ($tokens as $token) {
            $inTitle = mb_strpos($title, $token, 0, 'UTF-8') !== false;
            if (!$inTitle && mb_strpos($description, $token, 0, 'UTF-8') === false) continue 2;
            $titleMatches += (int) $inTitle;
        }
        $match = count($tokens) ? $titleMatches / count($tokens) : 1.0;
        $distanceScore = 1.0;
        if ($location) {
            $lat1 = deg2rad($location['lat']);
            $lat2 = deg2rad((float) $candidate['latitude']);
            $dlat = $lat2 - $lat1;
            $dlon = deg2rad((float) $candidate['longitude'] - $location['lon']);
            $a = sin($dlat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dlon / 2) ** 2;
            $distance = 6371 * 2 * asin(sqrt(max(0.0, min(1.0, $a))));
            if ($distance > $location['radius_km']) continue;
            $distanceScore = max(0.0, 1.0 - $distance / max($location['radius_km'], 1.0));
        }
        $created = new DateTimeImmutable($candidate['created_at'], new DateTimeZone('UTC'));
        $ageDays = ((float) $now->format('U.u') - (float) $created->format('U.u')) / 86400;
        $freshness = max(0.0, min(1.0, 1.0 - $ageDays / 30));
        $score = 0.4 * $match + 0.3 * $distanceScore + 0.2 * $freshness + 0.1 * $conditions[$candidate['condition']];
        $ranked[] = ['row' => $candidate, 'score' => $score];
    }
    usort($ranked, static function (array $a, array $b): int {
        return ($b['score'] <=> $a['score']) ?: ($a['row']['id'] <=> $b['row']['id']);
    });
    return array_map(static fn(array $item): array => $item['row'], $ranked);
}
