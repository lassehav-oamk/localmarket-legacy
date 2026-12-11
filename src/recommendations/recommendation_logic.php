<?php
declare(strict_types=1);

/** Rank trusted listing rows for a user at the supplied reference time. */
function rank_recommendations(
    array $candidates,
    array $views,
    array $favorites,
    int $userId,
    ?array $userCity,
    DateTimeImmutable $now
): array {
    $utc = new DateTimeZone('UTC');
    $nowSeconds = (float) $now->format('U.u');
    $timeOf = static function (string $value) use ($utc): float {
        return (float) (new DateTimeImmutable($value, $utc))->format('U.u');
    };

    $recentViews = [];
    foreach ($views as $view) {
        $time = $timeOf($view['viewed_at']);
        if ($time >= $nowSeconds - 90 * 86400 && $time <= $nowSeconds) {
            $recentViews[] = ['row' => $view, 'time' => $time];
        }
    }
    usort($recentViews, static function (array $a, array $b): int {
        return ($b['time'] <=> $a['time']) ?: ($b['row']['event_id'] <=> $a['row']['event_id']);
    });
    $recentViews = array_slice($recentViews, 0, 100);

    $activeFavorites = [];
    foreach ($favorites as $favorite) {
        $time = $timeOf($favorite['favorited_at']);
        if ($favorite['status'] === 'active' && $time <= $nowSeconds) {
            $activeFavorites[] = ['row' => $favorite, 'time' => $time];
        }
    }
    usort($activeFavorites, static function (array $a, array $b): int {
        return ($b['time'] <=> $a['time']) ?: ($a['row']['id'] <=> $b['row']['id']);
    });
    $activeFavorites = array_slice($activeFavorites, 0, 100);

    $categoryWeights = [];
    $prices = [];
    foreach ([[$recentViews, 1], [$activeFavorites, 3]] as [$events, $weight]) {
        foreach ($events as $event) {
            $row = $event['row'];
            $category = $row['category_id'];
            $categoryWeights[$category] = ($categoryWeights[$category] ?? 0) + $weight;
            $prices[] = $row['price_cents'];
        }
    }
    $maxWeight = $categoryWeights ? max($categoryWeights) : 0;
    $targetPrice = null;
    if ($prices) {
        sort($prices, SORT_NUMERIC);
        $count = count($prices);
        $middle = intdiv($count, 2);
        $targetPrice = $count % 2 ? $prices[$middle] : ($prices[$middle - 1] + $prices[$middle]) / 2;
    }

    $ranked = [];
    foreach ($candidates as $candidate) {
        if ($candidate['status'] !== 'active' || $candidate['user_id'] === $userId) {
            continue;
        }
        $categoryScore = $maxWeight ? ($categoryWeights[$candidate['category_id']] ?? 0) / $maxWeight : 0.0;
        $priceScore = $targetPrice === null ? 0.0 : max(0.0, 1.0 - abs($candidate['price_cents'] - $targetPrice) / max($targetPrice, 100));
        $distanceScore = 0.0;
        if ($userCity !== null) {
            $lat1 = deg2rad((float) $userCity['latitude']);
            $lat2 = deg2rad((float) $candidate['latitude']);
            $dlat = $lat2 - $lat1;
            $dlon = deg2rad((float) $candidate['longitude'] - (float) $userCity['longitude']);
            $a = sin($dlat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dlon / 2) ** 2;
            $distance = 6371 * 2 * asin(sqrt(max(0.0, min(1.0, $a))));
            $distanceScore = max(0.0, 1.0 - $distance / 500.0);
        }
        $ageDays = ($nowSeconds - $timeOf($candidate['created_at'])) / 86400;
        $freshness = max(0.0, min(1.0, 1.0 - $ageDays / 30.0));
        $score = 0.45 * $categoryScore + 0.20 * $priceScore + 0.20 * $distanceScore + 0.15 * $freshness;
        $ranked[] = ['row' => $candidate, 'score' => $score];
    }
    usort($ranked, static function (array $a, array $b): int {
        return ($b['score'] <=> $a['score']) ?: ($a['row']['id'] <=> $b['row']['id']);
    });
    return array_map(static fn(array $item): array => $item['row'], array_slice($ranked, 0, 20));
}
