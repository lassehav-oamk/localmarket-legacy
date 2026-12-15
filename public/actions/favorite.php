<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/listing_write/own.php';
[$userId] = own_start('/actions/favorite.php', 'POST');
$listingId = own_id($_POST['listing_id'] ?? null);
$action = $_POST['action'] ?? '';
$db = localmarket_db();

if ($action === 'add') {
    $insert = diagnostics_query($db, "INSERT INTO favorites (user_id, listing_id, created_at)
        SELECT ?, id, now() FROM listings WHERE id = ? AND status = 'active'
        ON CONFLICT (user_id, listing_id) DO NOTHING", [$userId, $listingId]);
    // Both an existing favorite and an unavailable listing insert zero rows.
    if ($insert->rowCount() === 0 && !diagnostics_query($db,
        "SELECT 1 FROM listings WHERE id = ? AND status = 'active'", [$listingId])->fetchColumn()) {
        listing_error(404, 'Ilmoitusta ei löytynyt.');
    }
} elseif ($action === 'remove') {
    diagnostics_query($db, 'DELETE FROM favorites WHERE user_id = ? AND listing_id = ?', [$userId, $listingId]);
} else {
    listing_error(400, 'Virheellinen toiminto.');
}

header('Location: /favorites.php', true, 303);
exit;
