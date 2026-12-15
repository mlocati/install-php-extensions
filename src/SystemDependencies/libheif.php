<?php

namespace IPE\SystemDependencies;

use IPE\Installer\State;
use IPE\OS;
use IPE\SystemDependency;
use IPE\SystemPackager\Packages;

/**
 * libheif and its codecs, used at runtime (for example by ImageMagick, to read and write HEIC and AVIF files): the packages that use libheif don't always require them.
 */
final class libheif extends SystemDependency
{
    /**
     * @public
     * @var string
     */
    const HANDLE = 'lib-heif';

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
        if ($this->os instanceof OS\Alpine) {
            // Since Alpine 3.24, the codecs of libheif have their own packages
            return new Packages(
                $this->os->getNumericVersion() >= 324 ? ['libheif-aom', 'libheif-x265'] : []
            );
        }
        if ($this->os instanceof OS\Debian) {
            // Since Debian 13, libheif only recommends its encoders
            return new Packages(
                $this->os->getNumericVersion() >= OS\Debian::TRIXIE ? ['libheif-plugin-aomenc', 'libheif-plugin-x265'] : []
            );
        }
        if ($this->os instanceof OS\Ubuntu) {
            // Since Ubuntu 24.04, libheif doesn't require its HEIC decoder and its encoders
            return new Packages(
                $this->os->getNumericVersion() >= OS\Ubuntu::NOBLE ? ['libheif-plugin-aomenc', 'libheif-plugin-libde265', 'libheif-plugin-x265'] : []
            );
        }
        if ($this->os instanceof OS\Posix\WolfiLike || $this->os instanceof OS\Posix\RHELLike || $this->os instanceof OS\MacOS) {
            // The packages that use libheif require what they need
            return new Packages();
        }

        throw $this->createUnknownPackagesException();
    }
}
