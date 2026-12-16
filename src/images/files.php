<?php
declare(strict_types=1);

const IMAGE_DIRECTORY = '/var/lib/localmarket/uploads';
const IMAGE_SIZES = [1920, 800, 200];

function is_image_key(mixed $key): bool
{
    return is_string($key) && preg_match('/\A[a-f0-9]{32}\z/', $key) === 1;
}
