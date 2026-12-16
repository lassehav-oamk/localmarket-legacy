<?php
declare(strict_types=1);

require_once __DIR__ . '/files.php';

function decode_listing_image(string $path, string $name): array
{
    $info = @getimagesize($path);
    if (!$info || $info[0] < 1 || $info[1] < 1) {
        throw new InvalidArgumentException();
    }
    [$width, $height, $type] = $info;
    // GD also allocates memory per row, even for extremely narrow images.
    if ($width * $height > 12000000 || max($width, $height) > 65535) {
        throw new LengthException();
    }

    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if ($type === IMAGETYPE_JPEG && in_array($extension, ['jpg', 'jpeg'], true)) {
        $ending = "\xff\xd9";
    } elseif ($type === IMAGETYPE_PNG && $extension === 'png') {
        $ending = "\0\0\0\0IEND\xae\x42\x60\x82";
    } else {
        throw new InvalidArgumentException();
    }
    if (file_get_contents($path, false, null, -strlen($ending)) !== $ending) {
        throw new InvalidArgumentException();
    }

    // A decoder may return a partial image alongside a corruption warning.
    ini_set('gd.jpeg_ignore_warning', '0');
    set_error_handler(static function (): never {
        throw new InvalidArgumentException();
    }, E_WARNING);
    try {
        $source = $type === IMAGETYPE_JPEG ? imagecreatefromjpeg($path) : imagecreatefrompng($path);
    } finally {
        restore_error_handler();
    }
    if (!$source || imagesx($source) !== $width || imagesy($source) !== $height) {
        throw new InvalidArgumentException();
    }

    $orientation = 1;
    if ($type === IMAGETYPE_JPEG) {
        $exif = @exif_read_data($path, 'IFD0');
        $orientation = (int) ($exif['Orientation'] ?? 1);
    }
    return [$source, $orientation];
}

function listing_image_version(GdImage $source, int $limit, int $orientation): string
{
    $width = imagesx($source);
    $height = imagesy($source);
    $scale = min(1, $limit / max($width, $height));
    $w = max(1, (int) round($width * $scale));
    $h = max(1, (int) round($height * $scale));
    $image = imagecreatetruecolor($w, $h);
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
    if (!imagecopyresampled($image, $source, 0, 0, 0, 0, $w, $h, $width, $height)) {
        throw new RuntimeException('Image resize failed');
    }

    // Orient the smaller copy to avoid rotating the full camera image.
    if (in_array($orientation, [2, 5, 7], true)) {
        imageflip($image, IMG_FLIP_HORIZONTAL);
    } elseif ($orientation === 4) {
        imageflip($image, IMG_FLIP_VERTICAL);
    }
    $image = match ($orientation) {
        3 => imagerotate($image, 180, 0),
        5, 8 => imagerotate($image, 90, 0),
        6, 7 => imagerotate($image, -90, 0),
        default => $image,
    };

    ob_start();
    try {
        $ok = imagejpeg($image, null, 82);
        $jpeg = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    if (!$ok || !$jpeg || !str_ends_with($jpeg, "\xff\xd9")) {
        throw new RuntimeException('Image encoding failed');
    }
    return $jpeg;
}
