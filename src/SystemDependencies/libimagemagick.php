<?php

namespace IPE\SystemDependencies;

use IPE\Extensions;
use IPE\Installer\State;
use IPE\OS;
use IPE\SystemDependency;
use IPE\SystemPackager\Packages;

final class libimagemagick extends SystemDependency
{
    /**
     * @public
     * @var string
     */
    const HANDLE = 'lib-imagemagick';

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
        if ($this->os instanceof OS\Posix\WolfiLike) {
            return new Packages(
                ['imagemagick-7'],
                ['imagemagick-7-dev']
            );
        }
        if ($this->os instanceof OS\Alpine) {
            $persistent = ['imagemagick', 'libgomp'];
            // Since Alpine 3.19 the formats have their own packages (apk installs imagemagick-pdf when ghostscript is installed)
            if ($this->os->getNumericVersion() >= 319) {
                $persistent = array_merge($persistent, ['imagemagick-heic', 'imagemagick-jpeg', 'imagemagick-jxl', 'imagemagick-raw', 'imagemagick-svg', 'imagemagick-tiff', 'imagemagick-webp']);
            }
            if ($this->os->getNumericVersion() >= 322) {
                $persistent[] = 'imagemagick-openexr';
            }
            if ($this->os->getNumericVersion() >= 323) {
                $persistent[] = 'imagemagick-jp2';
            }

            return new Packages(
                $persistent,
                ['imagemagick-dev']
            );
        }
        if ($this->os instanceof OS\Debian) {
            if ($this->os->getNumericVersion() <= OS\Debian::BOOKWORM) {
                return new Packages(
                    ['^libmagickwand-6.q16-[0-9]+$', '^libmagickcore-6.q16-[0-9]+-extra$'],
                    ['libmagickwand-dev']
                );
            }

            return new Packages(
                ['^libmagickwand-7.q16-[0-9]+$', '^libmagickcore-7.q16-[0-9]+-extra$'],
                ['libmagickwand-dev']
            );
        }
        if ($this->os instanceof OS\Ubuntu) {
            if ($this->os->getNumericVersion() <= OS\Ubuntu::TRUSTY) {
                return new Packages(
                    ['libmagickwand5', 'libmagickcore5-extra'],
                    ['libmagickwand-dev']
                );
            }
            if ($this->os->getNumericVersion() <= OS\Ubuntu::NOBLE) {
                return new Packages(
                    ['^libmagickwand-6.q16-[0-9]+$', '^libmagickcore-6.q16-[0-9]+-extra$'],
                    ['libmagickwand-dev']
                );
            }

            return new Packages(
                ['^libmagickwand-7.q16-[0-9]+$', '^libmagickcore-7.q16-[0-9]+-extra$'],
                ['libmagickwand-dev']
            );
        }
        if ($this->os instanceof OS\Posix\RHELLike) {
            if ($this->isImagickBuiltForImageMagick7OfRemi($state)) {
                // Remi doesn't provide ImageMagick7-devel
                return new Packages(
                    ['ImageMagick7-libs', 'ImageMagick7-djvu', 'ImageMagick7-heic']
                );
            }
            $persistent = ['ImageMagick-libs'];
            // The modules of DJVU and HEIC (also used for AVIF) have their own packages
            $isEnterpriseLinux = $this->os instanceof OS\Posix\RHELLike\EnterpriseLinux;
            if ($isEnterpriseLinux || $this->os instanceof OS\Fedora) {
                $persistent[] = 'ImageMagick-djvu';
                if ($this->os->getNumericVersion() >= ($isEnterpriseLinux ? 10 : 38)) {
                    $persistent[] = 'ImageMagick-heic';
                }
            }

            return new Packages(
                $persistent,
                ['ImageMagick-devel']
            );
        }
        if ($this->os instanceof OS\MacOS) {
            // The imagick formulae use imagemagick, which has no default font and fewer formats than imagemagick-full
            return new Packages(
                [$state->getExtensionSystemPackage(Extensions\imagick::HANDLE) === '' ? 'imagemagick-full' : 'imagemagick']
            );
        }

        throw $this->createUnknownPackagesException();
    }

    /**
     * On Enterprise Linux 8 and 9, the imagick packages of Remi use the ImageMagick 7 of Remi (ImageMagick7-*), not the ImageMagick 6 of EPEL (ImageMagick-*).
     *
     * @throws \IPE\Exception\IO
     * @throws \IPE\Exception\SystemPackager
     *
     * @return bool
     */
    private function isImagickBuiltForImageMagick7OfRemi(State $state)
    {
        if (!($this->os instanceof OS\Posix\RHELLike\EnterpriseLinux) || $this->os->getNumericVersion() > 9) {
            return false;
        }
        $package = $state->getExtensionSystemPackage(Extensions\imagick::HANDLE);
        if ($package === '') {
            return false;
        }
        $packager = $this->os->getSystemPackager();
        $newPackages = $packager->expandPackageList([$package]);
        if (isset($newPackages['ImageMagick7-libs'])) {
            return true;
        }

        return !isset($newPackages['ImageMagick-libs']) && in_array('ImageMagick7-libs', $packager->listInstalledPackages(), true);
    }
}
