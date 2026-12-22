<?php

require_once __DIR__ . '/_bootstrap.php';

echo 'Checking libvips... ';

$webp = Vips\Image::blank(8, 8)->writeToString(Vips\Format::Webp);
$image = Vips\Image::fromString($webp);
if ($image->width() !== 8 || $image->height() !== 8) {
    throw new TestFailedException("Vips\\Image returned a {$image->width()}x{$image->height()} image instead of 8x8");
}

echo "passed.\n";
