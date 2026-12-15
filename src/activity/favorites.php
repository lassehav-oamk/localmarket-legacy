<?php
declare(strict_types=1);

require_once __DIR__ . '/../listings/views.php';

function favorite_listings(PDO $db, int $userId): array
{
    return diagnostics_query($db, "SELECT l.id, l.title, l.price_cents, c.name AS city
        FROM favorites f
        JOIN listings l ON l.id = f.listing_id
        JOIN cities c ON c.id = l.city_id
        WHERE f.user_id = ? AND l.status = 'active'
        ORDER BY f.created_at DESC, l.id", [$userId])->fetchAll();
}

function favorite_form(int $listingId, bool $saved): void
{
    ?>
    <form class="favorite-form" method="post" action="/actions/favorite.php">
        <input type="hidden" name="csrf_token" value="<?= auth_csrf_token($_SESSION) ?>">
        <input type="hidden" name="listing_id" value="<?= $listingId ?>">
        <input type="hidden" name="action" value="<?= $saved ? 'remove' : 'add' ?>">
        <button type="submit"><?= $saved ? 'Poista suosikeista' : 'Lisää suosikkeihin' ?></button>
    </form>
    <?php
}
