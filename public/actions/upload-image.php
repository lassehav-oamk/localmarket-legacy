<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/listing_write/own.php';
require_once __DIR__ . '/../../src/images/upload.php';

// PHP discards all fields, including the form token, above post_max_size.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 8 * 1024 * 1024) {
    diagnostics_start('/actions/upload-image.php');
    header('Cache-Control: no-store');
    listing_error(413, 'Kuvatiedosto on liian suuri.');
}
[$userId] = own_start('/actions/upload-image.php', 'POST');
$listingId = own_id($_POST['listing_id'] ?? null);
$db = localmarket_db();
own_active_listing($db, $userId, $listingId);

try {
    if (count($_FILES) !== 1 || !isset($_FILES['image'])) {
        throw new InvalidArgumentException();
    }
    if (!save_listing_image($db, $userId, $listingId, $_FILES['image'])) {
        listing_error(409, 'Ilmoitusta ei voi enää muuttaa.');
    }
} catch (LengthException $error) {
    listing_error(413, 'Kuva on liian suuri. Enimmäiskoko on 8 MiB ja 12 megapikseliä.');
} catch (InvalidArgumentException $error) {
    listing_error(400, 'Valitse ehjä JPEG- tai PNG-kuva.');
}

header('Location: /edit-listing.php?id=' . $listingId, true, 303);
exit;
