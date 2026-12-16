<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/listing_write/own.php';
[$userId, $token] = own_start('/my-listings.php', 'GET');
$listings = diagnostics_query(localmarket_db(), 'SELECT id, title, price_cents, status
    FROM listings WHERE user_id = ? ORDER BY updated_at DESC, id DESC', [$userId])->fetchAll();
$statuses = ['active' => 'Myynnissä', 'sold' => 'Myyty', 'withdrawn' => 'Poistettu myynnistä'];

listing_header('Omat ilmoitukset', $userId, true);
?>
<div class="own-heading">
    <h1>Omat ilmoitukset</h1>
    <a href="/edit-listing.php">+ Uusi ilmoitus</a>
</div>
<?php if (!$listings): ?>
    <p>Sinulla ei vielä ole ilmoituksia.</p>
<?php endif ?>
<?php foreach ($listings as $listing): ?>
    <article>
        <div>
            <p><?= $statuses[$listing['status']] ?></p>
            <h2><?= listing_escape($listing['title']) ?></h2>
            <strong><?= number_format($listing['price_cents'] / 100, 2, ',', ' ') ?> €</strong>
        </div>
        <?php if ($listing['status'] === 'active'): ?>
            <div class="actions">
                <a href="/edit-listing.php?id=<?= $listing['id'] ?>">Muokkaa</a>
                <a href="/edit-listing.php?id=<?= $listing['id'] ?>#kuvat">Lisää kuva</a>
                <a href="/listing.php?id=<?= $listing['id'] ?>">Näytä ilmoitus</a>
                <details>
                    <summary>Sulje ilmoitus</summary>
                    <p>Suljettua ilmoitusta ei voi muokata eikä avata uudelleen.</p>
                    <form method="post" action="/actions/change-status.php">
                        <input type="hidden" name="csrf_token" value="<?= $token ?>">
                        <input type="hidden" name="id" value="<?= $listing['id'] ?>">
                        <button name="status" value="sold">Merkitse myydyksi</button>
                        <button name="status" value="withdrawn">Poista myynnistä</button>
                    </form>
                </details>
            </div>
        <?php endif ?>
    </article>
<?php endforeach ?>
</main>
</body>
</html>
