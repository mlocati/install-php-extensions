<?php

namespace IPE\SystemDependencies;

use IPE\Installer\State;
use IPE\OS;
use IPE\SystemDependency;
use IPE\SystemPackager\Packages;

/**
 * Ghostscript and its fonts, used at runtime (for example by ImageMagick, to read PDF, PS and EPS files and to draw text with its default fonts).
 */
final class ghostscript extends SystemDependency
{
    /**
     * @public
     * @var string
     */
    const HANDLE = 'ghostscript';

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
        if ($this->os instanceof OS\Posix\AlpineLike) {
            return new Packages(
                ['ghostscript', 'ghostscript-fonts']
            );
        }
        if ($this->os instanceof OS\Debian) {
            // Up to Debian 10, the default fonts of ImageMagick are the ones of gsfonts
            return new Packages(
                $this->os->getNumericVersion() <= OS\Debian::BUSTER ? ['ghostscript', 'gsfonts'] : ['ghostscript']
            );
        }
        if ($this->os instanceof OS\Ubuntu) {
            // Up to Ubuntu 20.04, the default fonts of ImageMagick are the ones of gsfonts
            return new Packages(
                $this->os->getNumericVersion() <= OS\Ubuntu::FOCAL ? ['ghostscript', 'gsfonts'] : ['ghostscript']
            );
        }
        if ($this->os instanceof OS\Posix\RHELLike || $this->os instanceof OS\MacOS) {
            return new Packages(
                ['ghostscript']
            );
        }

        throw $this->createUnknownPackagesException();
    }
}
