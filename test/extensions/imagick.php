<?php

require_once __DIR__ . '/_bootstrap.php';

echo 'Checking imagick... ';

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

// The formats of the libraries that ImageMagick has been built with must be available: some distros put their modules in packages that are installed only together with other packages
$formats = array_map('strtoupper', Imagick::queryFormats());
$configureOptions = method_exists('Imagick', 'getConfigureOptions') ? Imagick::getConfigureOptions('DELEGATES') : [];
$delegates = isset($configureOptions['DELEGATES']) ? preg_split('/\s+/', trim($configureOptions['DELEGATES'])) : [];
$missingFormats = [];
foreach (['djvu' => 'DJVU', 'heic' => 'HEIC', 'jp2' => 'JP2', 'openjp2' => 'JP2', 'jxl' => 'JXL', 'openexr' => 'EXR', 'raw' => 'DNG', 'webp' => 'WEBP', 'wmf' => 'WMF'] as $delegate => $format) {
    if (in_array($delegate, $delegates, true) && !in_array($format, $formats, true)) {
        $missingFormats[] = $format;
    }
}
if ($missingFormats !== []) {
    throw new TestFailedException('Imagick does not support these formats, even if ImageMagick has been built with their libraries: ' . implode(', ', $missingFormats));
}

// ImageMagick reads PDF files with Ghostscript
if (in_array('PDF', $formats, true)) {
    $pdf = "%PDF-1.1\n";
    $offsets = [];
    foreach (['<</Type/Catalog/Pages 2 0 R>>', '<</Type/Pages/Kids[3 0 R]/Count 1>>', '<</Type/Page/Parent 2 0 R/MediaBox[0 0 4 3]>>'] as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1) . " 0 obj\n{$object}\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 4\n0000000000 65535 f \n";
    foreach ($offsets as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }
    $pdf .= "trailer\n<</Size 4/Root 1 0 R>>\nstartxref\n{$xref}\n%%EOF\n";
    try {
        $imagick = new Imagick();
        $imagick->readImageBlob($pdf);
    } catch (ImagickException $x) {
        // Some distros (like Debian 12) forbid reading PDF files in the security policy of ImageMagick
        if (strpos($x->getMessage(), 'security policy') === false) {
            throw new TestFailedException('Imagick failed to read a PDF file: ' . $x->getMessage());
        }
    }
}

// Writing text without choosing a font requires the default fonts of ImageMagick
try {
    $imagick = new Imagick();
    $imagick->newImage(40, 20, 'white');
    $imagick->annotateImage(new ImagickDraw(), 1, 15, 0, 'IPE');
} catch (ImagickException $x) {
    throw new TestFailedException('Imagick failed to write a text: ' . $x->getMessage());
}

echo "passed.\n";
