<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/listing_write/own.php';
[$userId] = own_start('/actions/change-status.php', 'POST');
$id = own_id($_POST['id'] ?? null);
$status = $_POST['status'] ?? '';
if (!in_array($status, ['sold', 'withdrawn'], true)) {
    listing_error(400, 'Virheellinen ilmoituksen tila.');
}

$db = localmarket_db();
own_active_listing($db, $userId, $id);
own_saved(diagnostics_query($db, "UPDATE listings SET status = ?, updated_at = now()
    WHERE id = ? AND user_id = ? AND status = 'active'", [$status, $id, $userId]));
