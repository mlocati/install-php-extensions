<?php

namespace IPE\SystemDependencies;

use IPE\Installer\State;
use IPE\OS;
use IPE\SystemDependency;
use IPE\SystemPackager\Packages;

/**
 * The ImageMagick 7 of the remi-safe repository of Remi, installed next to the ImageMagick 6 of EPEL on Enterprise Linux 8 and 9 (and used by the imagick packages of Remi).
 */
final class libimagemagick7 extends SystemDependency
{
    /**
     * @public
     * @var string
     */
    const HANDLE = 'lib-imagemagick7';

    /**
     * {@inheritdoc}
     *
     * @see \IPE\SystemDependency::getHandle()
     */
    public static function getHandle()
    {
        return self::HANDLE;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\SystemDependency::getSystemPackages()
     */
    public function getSystemPackages(State $state)
    {
        if (!($this->os instanceof OS\Posix\RHELLike\EnterpriseLinux) || $this->os->getNumericVersion() > 9) {
            throw $this->createNotProvidedException();
        }

        // ImageMagick7-libs reads PDF, PS and EPS with the ghostscript library (libgs), and requires the fonts it draws text with: only the modules of DJVU and HEIC (also used for AVIF) are in their own packages.
        // There are no development files: remi-safe doesn't provide ImageMagick7-devel, and this is only needed by the imagick packages of Remi
        return new Packages(
            ['ImageMagick7-libs', 'ImageMagick7-djvu', 'ImageMagick7-heic']
        );
    }
}
