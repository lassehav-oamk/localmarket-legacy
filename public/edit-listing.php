<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/listing_write/own.php';
[$userId, $token] = own_start('/edit-listing.php', 'GET');
$db = localmarket_db();
$id = isset($_GET['id']) ? own_id($_GET['id']) : null;
$listing = $id === null ? [] : own_active_listing($db, $userId, $id);
$photos = $id === null ? [] : listing_photos($db, $id);
$heading = $id === null ? 'Uusi ilmoitus' : 'Muokkaa ilmoitusta';
$categories = diagnostics_query($db, 'SELECT id, name FROM categories ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
$cities = diagnostics_query($db, 'SELECT id, name FROM cities ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
$ready = $categories && $cities;
$choices = [
    'category_id' => ['Kategoria', $categories],
    'city_id' => ['Kaupunki', $cities],
    'condition' => ['Kunto', LISTING_CONDITIONS],
];

listing_header($heading, $userId, true);
?>
<a class="back" href="/my-listings.php">← Omat ilmoitukset</a>
<h1><?= $heading ?></h1>
<form class="editor" method="post" action="/actions/save-listing.php">
    <input type="hidden" name="csrf_token" value="<?= $token ?>">
    <?php if ($id !== null): ?>
        <input type="hidden" name="id" value="<?= $id ?>">
    <?php endif ?>
    <label class="wide">Otsikko
        <input name="title" required maxlength="120" value="<?= listing_escape($listing['title'] ?? '') ?>">
    </label>
    <label class="wide">Kuvaus (valinnainen)
        <textarea name="description" rows="5" maxlength="4000">
<?= listing_escape($listing['description'] ?? '') ?></textarea>
    </label>
    <label>Hinta (€)
        <input name="price" inputmode="decimal" placeholder="12,50" required
            value="<?= $listing ? number_format($listing['price_cents'] / 100, 2, ',', '') : '' ?>">
    </label>
    <?php foreach ($choices as $field => [$label, $options]): ?>
        <label><?= $label ?>
            <select name="<?= $field ?>" required>
                <option value="">Valitse</option>
                <?php foreach ($options as $key => $name): ?>
                    <option value="<?= $key ?>" <?= ($listing[$field] ?? null) === $key ? 'selected' : '' ?>><?= listing_escape($name) ?></option>
                <?php endforeach ?>
            </select>
        </label>
    <?php endforeach ?>
    <?php if (!$ready): ?>
        <p class="wide">Ilmoitusta ei voi tallentaa, koska kategoriat tai kaupungit puuttuvat.</p>
    <?php endif ?>
    <?php if ($id === null): ?>
        <p class="wide">Voit lisätä kuvia julkaisun jälkeen omissa ilmoituksissasi.</p>
    <?php endif ?>
    <button type="submit" <?= $ready ? '' : 'disabled' ?>><?= $listing ? 'Tallenna muutokset' : 'Julkaise ilmoitus' ?></button>
    <a href="/my-listings.php">Peruuta</a>
</form>
<?php if ($id !== null): ?>
    <h2 id="kuvat">Ilmoituksen kuvat</h2>
    <?php if ($photos): ?>
        <div class="photo-strip">
            <?php foreach ($photos as $index => $photo): ?>
                <a href="<?= listing_escape(listing_photo_url($photo, 1920)) ?>">
                    <img src="<?= listing_escape(listing_photo_url($photo, 200)) ?>" alt="Avaa kuva <?= $index + 1 ?>">
                </a>
            <?php endforeach ?>
        </div>
    <?php endif ?>
    <form class="upload-form" method="post" action="/actions/upload-image.php" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= $token ?>">
        <input type="hidden" name="listing_id" value="<?= $id ?>">
        <label>Valitse kuva
            <input type="file" name="image" required accept="image/jpeg,image/png" aria-describedby="image-hint">
        </label>
        <button type="submit">Lisää kuva</button>
        <p id="image-hint">JPEG tai PNG, enintään 8 MiB ja 12 megapikseliä. Ensimmäinen kuva näkyy hakutuloksissa.</p>
        <p>Tallenna ilmoituksen muutokset ennen kuvan lisäämistä.</p>
    </form>
<?php endif ?>
</main>
</body>
</html>
