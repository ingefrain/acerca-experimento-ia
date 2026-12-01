<?php
// CLI only. Runs inside the resource-limited conversion process tree.
if (PHP_SAPI !== 'cli' || $argc !== 5 || ! extension_loaded('gd') || ! function_exists('imagewebp')) exit(2);
[$script, $source, $target, $quality, $thumbWidth] = $argv;
$info = @getimagesize($source);
if (! $info || $info[2] !== IMAGETYPE_PNG || $info[0] * $info[1] > 12000000) exit(3);
$image = @imagecreatefrompng($source);
if (! $image) exit(4);
imagepalettetotruecolor($image);
if (! imagewebp($image, $target, (int) $quality)) exit(5);
if ((int) $thumbWidth > 0) {
    $width = min((int) $thumbWidth, imagesx($image));
    $height = max(1, (int) round(imagesy($image) * $width / imagesx($image)));
    $thumb = imagecreatetruecolor($width, $height);
    imagecopyresampled($thumb, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
    if (! imagewebp($thumb, dirname($target).'/thumbnail.webp', (int) $quality)) exit(6);
    imagedestroy($thumb);
}
imagedestroy($image);
