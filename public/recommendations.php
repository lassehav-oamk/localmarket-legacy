<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/listings/views.php';
$userId = listing_start('/recommendations.php');
if ($userId === null) {
    listing_error(401, 'Kirjaudu sisään nähdäksesi suositukset.');
}

listing_header('Suositukset', $userId);
?>
<a class="back" href="/index.php">← Kaikki ilmoitukset</a>
<h1>Suositukset</h1>
<p>Suosikkisi ja katsomasi ilmoitukset vaikuttavat siihen, mitä näet ensimmäisenä.</p>
<noscript>Ota JavaScript käyttöön nähdäksesi suositukset.</noscript>
<p id="status" role="status"></p>
<a id="retry" href="/recommendations.php" hidden>Yritä uudelleen</a>
<a id="login" href="/login.php" hidden>Kirjaudu sisään</a>
<ol id="recommendations"></ol>
<script src="/assets/recommendations.js"></script>
</main>
</body>
</html>
