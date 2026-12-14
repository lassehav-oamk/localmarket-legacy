<?php
declare(strict_types=1);

/** Return a reusable sample image for a positive listing ID. */
function localmarket_sample_image(int $listingId): string
{
    if ($listingId < 1) {
        throw new InvalidArgumentException('Listing ID must be positive');
    }
    $images = [
        'sneakers.png', 'television.png', 'chair.png', 'boots.png', 'jacket.png',
        'coffee-maker.png', 'lamp.png', 'bookshelf.png', 'backpack.png', 'bicycle.png',
    ];
    return '/assets/sample-images/' . $images[($listingId - 1) % count($images)];
}
