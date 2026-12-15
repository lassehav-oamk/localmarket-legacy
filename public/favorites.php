<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/activity/favorites.php';
$userId = listing_start('/favorites.php');
if ($userId === null) {
    listing_error(401, 'Kirjaudu sisään nähdäksesi suosikkisi.');
}
$items = favorite_listings(localmarket_db(), $userId);

listing_header('Suosikit', $userId);
?>
<a class="back" href="/index.php">← Kaikki ilmoitukset</a>
<h1>Suosikit</h1>
<?php if (!$items): ?>
    <p>Suosikeissasi ei ole myynnissä olevia tuotteita.</p>
<?php else: ?>
    <ul class="favorites">
        <?php foreach ($items as $item): ?>
            <li>
                <div>
                    <h2><a href="/listing.php?id=<?= $item['id'] ?>"><?= listing_escape($item['title']) ?></a></h2>
                    <p><?= listing_escape($item['city']) ?></p>
                    <strong><?= number_format($item['price_cents'] / 100, 2, ',', ' ') ?> €</strong>
                </div>
                <?php favorite_form($item['id'], true); ?>
            </li>
        <?php endforeach ?>
    </ul>
<?php endif ?>
</main>
</body>
</html>
