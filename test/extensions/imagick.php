<?php

require_once __DIR__ . '/_bootstrap.php';

echo 'Checking imagick... ';

$version = phpversion('imagick');
if (!is_string($version) || !preg_match('/^\d+\.\d+\.\d+/', $version)) {
    throw new TestFailedException('Unexpected version of imagick: ' . var_export($version, true));
}

$missingFormats = array_diff(['BMP', 'GIF', 'JPG', 'PNG', 'SVG', 'TIFF'], array_map('strtoupper', Imagick::queryFormats()));
// The TIFF module of the ImageMagick of Debian 9 can't be loaded when the symbols are resolved at startup (LD_BIND_NOW is set by the tests): it uses ThrowTIFFException(), which is not defined
if (getenv('LD_BIND_NOW') && is_file('/etc/debian_version') && strpos((string) file_get_contents('/etc/debian_version'), '9.') === 0) {
    $missingFormats = array_diff($missingFormats, ['TIFF']);
}
if ($missingFormats !== []) {
    throw new TestFailedException('Imagick does not support these formats: ' . implode(', ', $missingFormats));
}
$imagick = new Imagick();
$imagick->newImage(2, 1, 'white', 'png');
if ($imagick->getImageWidth() !== 2) {
    throw new TestFailedException('Imagick::getImageWidth() returned an unexpected value');
}

echo "passed.\n";
