<?php

/**
 * Build Android launcher icons from mobile/resources/mobile_icon.png.
 * The site logo (public/images/logo.jpeg) is not touched.
 *
 *   php mobile/scripts/apply-icon.php
 */

$root = dirname(__DIR__);
$sourcePath = $root.'/resources/mobile_icon.png';
if (! is_file($sourcePath)) {
    $sourcePath = $root.'/resources/icon.png';
}

$res = $root.'/android/app/src/main/res';
$publicIcon = dirname($root).'/public/images/app-icon.png';

$info = getimagesize($sourcePath);
$source = match ($info[2] ?? 0) {
    IMAGETYPE_PNG => imagecreatefrompng($sourcePath),
    IMAGETYPE_JPEG => imagecreatefromjpeg($sourcePath),
    default => false,
};

if ($source === false) {
    fwrite(STDERR, "Unsupported image: {$sourcePath}\n");
    exit(1);
}

$width = imagesx($source);
$height = imagesy($source);
$blue = imagecolorat($source, intdiv($width, 2), min($height - 1, 80));
$fill = imagecolorallocate(
    $source,
    ($blue >> 16) & 255,
    ($blue >> 8) & 255,
    $blue & 255,
);

floodNearWhite($source, 0, 0, $fill);
floodNearWhite($source, $width - 1, 0, $fill);
floodNearWhite($source, 0, $height - 1, $fill);
floodNearWhite($source, $width - 1, $height - 1, $fill);

$sizes = [
    'mipmap-mdpi' => 48,
    'mipmap-hdpi' => 72,
    'mipmap-xhdpi' => 96,
    'mipmap-xxhdpi' => 144,
    'mipmap-xxxhdpi' => 192,
];
$foreground = [
    'mipmap-mdpi' => 108,
    'mipmap-hdpi' => 162,
    'mipmap-xhdpi' => 216,
    'mipmap-xxhdpi' => 324,
    'mipmap-xxxhdpi' => 432,
];

foreach ($sizes as $folder => $size) {
    $icon = scale($source, $size);
    savePng($icon, $res.'/'.$folder.'/ic_launcher.png');
    savePng(scale($source, $size), $res.'/'.$folder.'/ic_launcher_round.png');
}

foreach ($foreground as $folder => $size) {
    savePng(scale($source, $size), $res.'/'.$folder.'/ic_launcher_foreground.png');
}

savePng(scale($source, 192), $publicIcon);
savePng(scale($source, 192), dirname($root).'/public/images/pwa-192.png');
savePng(scale($source, 512), dirname($root).'/public/images/pwa-512.png');

$red = ($blue >> 16) & 255;
$green = ($blue >> 8) & 255;
$blueChannel = $blue & 255;
$hex = sprintf('#%02X%02X%02X', $red, $green, $blueChannel);
file_put_contents(
    $res.'/values/ic_launcher_background.xml',
    <<<XML
<?xml version="1.0" encoding="utf-8"?>
<resources>
    <color name="ic_launcher_background">{$hex}</color>
</resources>

XML
);

echo "icons written from {$sourcePath}, background {$hex}\n";

function floodNearWhite($image, int $startX, int $startY, int $fill): void
{
    $width = imagesx($image);
    $height = imagesy($image);
    $stack = [[$startX, $startY]];
    $seen = [];

    while ($stack !== []) {
        [$x, $y] = array_pop($stack);
        if ($x < 0 || $y < 0 || $x >= $width || $y >= $height) {
            continue;
        }

        $key = $x + ($y * $width);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;

        $color = imagecolorat($image, $x, $y);
        $red = ($color >> 16) & 255;
        $green = ($color >> 8) & 255;
        $blue = $color & 255;
        if ($red < 245 || $green < 245 || $blue < 245) {
            continue;
        }

        imagesetpixel($image, $x, $y, $fill);
        $stack[] = [$x + 1, $y];
        $stack[] = [$x - 1, $y];
        $stack[] = [$x, $y + 1];
        $stack[] = [$x, $y - 1];
    }
}

function scale($source, int $size)
{
    $canvas = imagecreatetruecolor($size, $size);
    imagecopyresampled(
        $canvas,
        $source,
        0,
        0,
        0,
        0,
        $size,
        $size,
        imagesx($source),
        imagesy($source),
    );

    return $canvas;
}

function savePng($image, string $path): void
{
    imagepng($image, $path);
    imagedestroy($image);
}
