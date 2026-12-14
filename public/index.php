<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/listings/views.php';
$userId = listing_start('/index.php');
$db = localmarket_db();
$categories = diagnostics_query($db, 'SELECT id, name FROM categories ORDER BY name')->fetchAll();
$cities = diagnostics_query($db, 'SELECT id, name, latitude, longitude FROM cities ORDER BY name')->fetchAll();

listing_header('Ilmoitukset', $userId);
?>
<h1>Ilmoitukset</h1>
<form id="search" role="search" method="get" action="/ajax/search.php">
    <label class="query">Hakusana
        <input type="search" name="q" placeholder="Mitä etsit?">
    </label>
    <label class="category">Kategoria
        <select name="category_id">
            <option value="">Kaikki</option>
            <?php foreach ($categories as $category): ?>
                <option value="<?= (int) $category['id'] ?>"><?= listing_escape($category['name']) ?></option>
            <?php endforeach ?>
        </select>
    </label>
    <label class="condition">Kunto
        <select name="condition">
            <option value="">Kaikki</option>
            <?php foreach (LISTING_CONDITIONS as $value => $name): ?>
                <option value="<?= $value ?>"><?= $name ?></option>
            <?php endforeach ?>
        </select>
    </label>
    <label class="city">Kaupunki
        <select name="city_id">
            <option value="">Kaikki</option>
            <?php foreach ($cities as $city): ?>
                <option value="<?= (int) $city['id'] ?>" data-lat="<?= listing_escape($city['latitude']) ?>"
                    data-lon="<?= listing_escape($city['longitude']) ?>"><?= listing_escape($city['name']) ?></option>
            <?php endforeach ?>
        </select>
    </label>
    <label>Säde (km)
        <input type="number" name="radius_km" min="0" max="1000" step="any" inputmode="decimal" placeholder="0">
    </label>
    <label>Hinta alkaen (€)
        <input type="number" name="min_price" min="0" max="1000000" step="0.01" inputmode="decimal">
    </label>
    <label>Hinta enintään (€)
        <input type="number" name="max_price" min="0" max="1000000" step="0.01" inputmode="decimal">
    </label>
    <button type="submit">
        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
            <circle cx="10" cy="10" r="7"/><path d="M15 15l6 6"/>
        </svg>
        Hae
    </button>
</form>
<noscript>Ota JavaScript käyttöön nähdäksesi ilmoitukset.</noscript>
<p id="status" role="status"></p>
<ul id="results"></ul>
<script src="/assets/listings.js"></script>
</main>
</body>
</html>
