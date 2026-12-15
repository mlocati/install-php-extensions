<?php

require_once __DIR__ . '/_bootstrap.php';

echo 'Checking imagick... ';

$version = phpversion('imagick');
if (!is_string($version) || !preg_match('/^\d+\.\d+\.\d+/', $version)) {
    throw new TestFailedException('Unexpected version of imagick: ' . var_export($version, true));
}

$formats = array_map('strtoupper', Imagick::queryFormats());
$missingFormats = array_diff(['BMP', 'GIF', 'JPG', 'PNG', 'SVG', 'TIFF'], $formats);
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

// Some distros ship the modules of the formats in separate packages: the libraries ImageMagick has been built with tell which formats to expect
$builtWith = [];
if (method_exists('Imagick', 'getConfigureOptions')) {
    $options = Imagick::getConfigureOptions('DELEGATES');
    $builtWith = isset($options['DELEGATES']) ? (preg_split('/\s+/', $options['DELEGATES'], -1, PREG_SPLIT_NO_EMPTY) ?: []) : [];
}
$expectedFormats = [];
foreach (['djvu' => 'DJVU', 'heic' => 'HEIC', 'jp2' => 'JP2', 'jxl' => 'JXL', 'openexr' => 'EXR', 'openjp2' => 'JP2', 'raw' => 'DNG', 'webp' => 'WEBP', 'wmf' => 'WMF'] as $library => $format) {
    if (in_array($library, $builtWith, true)) {
        $expectedFormats[] = $format;
    }
}
$missingFormats = array_diff($expectedFormats, $formats);
if ($missingFormats !== []) {
    throw new TestFailedException('ImageMagick has been built with the libraries for these formats, but Imagick does not support them: ' . implode(', ', $missingFormats));
}

// ImageMagick needs Ghostscript to read PDF files (sample.pdf is our own minimal file: an empty page)
if (in_array('PDF', $formats, true)) {
    try {
        new Imagick(__DIR__ . '/imagick/sample.pdf');
    } catch (ImagickException $x) {
        // Some distros (like Debian 12) forbid PDF in the security policy of ImageMagick
        if (strpos($x->getMessage(), 'security policy') === false) {
            throw new TestFailedException('Imagick failed to read a PDF file: ' . $x->getMessage());
        }
    }
}

// The imagick formulae of Homebrew use an ImageMagick without default font
if (PHP_OS !== 'Darwin' || getInstalledExtensionOrigin('imagick') !== 'system package') {
    try {
        $imagick = new Imagick();
        $imagick->newImage(40, 20, 'white');
        $imagick->annotateImage(new ImagickDraw(), 2, 15, 0, 'IPE');
    } catch (ImagickException $x) {
        throw new TestFailedException('Imagick failed to draw a text with the default font: ' . $x->getMessage());
    }
}

echo "passed.\n";
