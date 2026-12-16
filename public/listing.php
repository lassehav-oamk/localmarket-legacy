<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/listings/views.php';
require_once __DIR__ . '/../src/activity/history.php';
require_once __DIR__ . '/../src/activity/favorites.php';
$userId = listing_start('/listing.php');
$id = $_GET['id'] ?? '';
if (!is_string($id) || !ctype_digit($id) || !filter_var($id, FILTER_VALIDATE_INT)) {
    listing_error(404, 'Ilmoitusta ei löytynyt.');
}

$db = localmarket_db();
$listing = diagnostics_query($db, "SELECT l.title, l.description, l.price_cents, l.condition, l.created_at,
        c.name AS category, city.name AS city, u.display_name
    FROM listings l
    JOIN users u ON u.id = l.user_id
    JOIN categories c ON c.id = l.category_id
    JOIN cities city ON city.id = l.city_id
    WHERE l.id = ? AND l.status = 'active'", [$id])->fetch();
if (!$listing) {
    listing_error(404, 'Ilmoitusta ei löytynyt.');
}
$photos = listing_photos($db, (int) $id);
$photo = $photos[0] ?? localmarket_sample_image((int) $id);
$saved = $userId !== null && diagnostics_query($db,
    'SELECT 1 FROM favorites WHERE user_id = ? AND listing_id = ?', [$userId, $id])->fetchColumn();
record_listing_view($db, $userId, (int) $id);

listing_header($listing['title'], $userId);
?>
<a class="back" href="/index.php">← Kaikki ilmoitukset</a>
<article>
    <div>
        <a class="photo" href="<?= listing_escape(listing_photo_url($photo, 1920)) ?>">
            <img src="<?= listing_escape(listing_photo_url($photo, 800)) ?>" alt="<?= listing_escape($listing['title']) ?>">
            <span>Avaa täysikokoinen kuva</span>
        </a>
        <?php if (count($photos) > 1): ?>
            <div class="photo-strip">
                <?php foreach (array_slice($photos, 1) as $index => $extra): ?>
                    <a href="<?= listing_escape(listing_photo_url($extra, 1920)) ?>">
                        <img src="<?= listing_escape(listing_photo_url($extra, 200)) ?>" loading="lazy"
                            alt="Avaa kuva <?= $index + 2 ?>">
                    </a>
                <?php endforeach ?>
            </div>
        <?php endif ?>
    </div>
    <div class="info">
        <p><?= listing_escape($listing['category']) ?></p>
        <h1><?= listing_escape($listing['title']) ?></h1>
        <strong><?= number_format($listing['price_cents'] / 100, 2, ',', ' ') ?> €</strong>
        <dl>
            <dt>Kunto</dt><dd><?= LISTING_CONDITIONS[$listing['condition']] ?></dd>
            <dt>Kaupunki</dt><dd><?= listing_escape($listing['city']) ?></dd>
            <dt>Julkaistu</dt><dd><?= gmdate('j.n.Y', strtotime($listing['created_at'])) ?></dd>
            <dt>Myyjä</dt><dd><?= listing_escape($listing['display_name']) ?></dd>
        </dl>
        <h2>Kuvaus</h2>
        <p class="description"><?= listing_escape($listing['description']) ?></p>
        <?php if ($userId !== null): ?>
            <div class="favorite-actions">
                <?php favorite_form((int) $id, $saved); ?>
                <a href="/favorites.php">Suosikit</a>
            </div>
        <?php endif ?>
    </div>
</article>
</main>
</body>
</html>
