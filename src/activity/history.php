<?php
declare(strict_types=1);

function record_listing_view(PDO $db, ?int $userId, int $listingId): void
{
    if ($userId !== null) {
        diagnostics_query($db, 'INSERT INTO view_history (user_id, listing_id, viewed_at)
            VALUES (?, ?, now())', [$userId, $listingId]);
    }
}
