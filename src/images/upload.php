<?php
declare(strict_types=1);

require_once __DIR__ . '/processing.php';

function save_listing_image(PDO $db, int $userId, int $listingId, array $file): bool
{
    global $diagnostics;
    if (in_array($file['error'] ?? null, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        throw new LengthException();
    }
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])
        || $file['full_path'] !== $file['name'] || strpbrk($file['name'], "/\\:") !== false) {
        throw new InvalidArgumentException();
    }
    if (filesize($file['tmp_name']) > 8 * 1024 * 1024) {
        throw new LengthException();
    }

    $start = hrtime(true);
    [$source, $orientation] = decode_listing_image($file['tmp_name'], $file['name']);
    $key = bin2hex(random_bytes(16));
    $final = IMAGE_DIRECTORY . '/' . $key;
    $directory = IMAGE_DIRECTORY . '/.' . $key;
    if (!mkdir($directory, 0700)) {
        throw new RuntimeException('Image storage unavailable');
    }

    $saved = false;
    try {
        foreach (IMAGE_SIZES as $limit) {
            $jpeg = listing_image_version($source, $limit, $orientation);
            if (file_put_contents("$directory/$limit.jpg", $jpeg) !== strlen($jpeg)) {
                throw new RuntimeException('Image write failed');
            }
        }
        unset($source, $jpeg);
        if (isset($diagnostics)) {
            $diagnostics['image_elapsed_ms'] = (hrtime(true) - $start) / 1e6;
        }

        // Recheck after processing and serialize position assignment for this listing.
        $db->beginTransaction();
        $active = diagnostics_query($db, "SELECT id FROM listings
            WHERE id = ? AND user_id = ? AND status = 'active' FOR UPDATE", [$listingId, $userId]);
        if (!$active->fetchColumn()) {
            return false;
        }
        diagnostics_query($db, 'INSERT INTO images (listing_id, relative_key, position, created_at)
            SELECT ?, ?, COALESCE(MAX(position), -1) + 1, now() FROM images WHERE listing_id = ?',
            [$listingId, $key, $listingId]);
        if (!rename($directory, $final)) {
            throw new RuntimeException('Image publication failed');
        }
        $directory = $final;
        $saved = $db->commit();
        return $saved;
    } finally {
        if (!$saved) {
            foreach (IMAGE_SIZES as $limit) {
                $path = "$directory/$limit.jpg";
                if (is_file($path)) {
                    unlink($path);
                }
            }
            rmdir($directory);
            if ($db->inTransaction()) {
                $db->rollBack();
            }
        }
    }
}
