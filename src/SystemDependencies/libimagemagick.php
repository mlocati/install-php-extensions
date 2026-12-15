<?php

namespace IPE\SystemDependencies;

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
            // ImageMagick reads PDF, PS and EPS with ghostscript, and draws text with the fonts of ghostscript by default
            return new Packages(
                ['imagemagick-7', 'ghostscript', 'ghostscript-fonts'],
                ['imagemagick-7-dev']
            );
        }
        if ($this->os instanceof OS\Alpine) {
            // ImageMagick draws text with the fonts of ghostscript by default (see /etc/ImageMagick-*/type-ghostscript.xml)
            $persistent = ['imagemagick', 'libgomp', 'ghostscript-fonts'];
            // Since Alpine 3.19, the modules of the formats are installed only if their libraries (or programs) are installed
            if ($this->os->getNumericVersion() >= 319) {
                $persistent = array_merge($persistent, ['ghostscript', 'libheif', 'libjpeg-turbo', 'libjxl', 'libraw', 'librsvg', 'libwebp', 'tiff']);
            }
            if ($this->os->getNumericVersion() >= 322) {
                // imagemagick-openexr
                $persistent[] = 'openexr-libopenexr';
            }
            if ($this->os->getNumericVersion() >= 323) {
                // imagemagick-jp2
                $persistent[] = 'openjpeg';
            }
            if ($this->os->getNumericVersion() >= 324) {
                $persistent = array_merge($persistent, ['libheif-aom', 'libheif-x265']);
            }

            return new Packages(
                $persistent,
                ['imagemagick-dev']
            );
        }
        if ($this->os instanceof OS\Debian) {
            if ($this->os->getNumericVersion() <= OS\Debian::BOOKWORM) {
                // Up to Debian 10, ImageMagick draws text with the fonts of gsfonts by default (see /etc/ImageMagick-6/type-ghostscript.xml)
                return new Packages(
                    array_merge(['^libmagickwand-6.q16-[0-9]+$', '^libmagickcore-6.q16-[0-9]+-extra$', 'ghostscript'], $this->os->getNumericVersion() <= OS\Debian::BUSTER ? ['gsfonts'] : []),
                    ['libmagickwand-dev']
                );
            }

            // libheif only recommends its encoders (AVIF and HEIC)
            return new Packages(
                ['^libmagickwand-7.q16-[0-9]+$', '^libmagickcore-7.q16-[0-9]+-extra$', 'libheif-plugin-aomenc', 'libheif-plugin-x265', 'ghostscript'],
                ['libmagickwand-dev']
            );
        }
        if ($this->os instanceof OS\Ubuntu) {
            // Up to Ubuntu 20.04, ImageMagick draws text with the fonts of gsfonts by default (see /etc/ImageMagick-6/type-ghostscript.xml)
            $fonts = $this->os->getNumericVersion() <= OS\Ubuntu::FOCAL ? ['gsfonts'] : [];
            if ($this->os->getNumericVersion() <= OS\Ubuntu::TRUSTY) {
                return new Packages(
                    array_merge(['libmagickwand5', 'libmagickcore5-extra', 'ghostscript'], $fonts),
                    ['libmagickwand-dev']
                );
            }
            // Since Ubuntu 24.04, libheif doesn't depend on the plugins of the HEIC decoder and of the AVIF and HEIC encoders
            $heifPlugins = $this->os->getNumericVersion() >= OS\Ubuntu::NOBLE ? ['libheif-plugin-aomenc', 'libheif-plugin-libde265', 'libheif-plugin-x265'] : [];
            if ($this->os->getNumericVersion() <= OS\Ubuntu::NOBLE) {
                return new Packages(
                    array_merge(['^libmagickwand-6.q16-[0-9]+$', '^libmagickcore-6.q16-[0-9]+-extra$', 'ghostscript'], $fonts, $heifPlugins),
                    ['libmagickwand-dev']
                );
            }

            return new Packages(
                array_merge(['^libmagickwand-7.q16-[0-9]+$', '^libmagickcore-7.q16-[0-9]+-extra$', 'ghostscript'], $heifPlugins),
                ['libmagickwand-dev']
            );
        }
        if ($this->os instanceof OS\Posix\RHELLike) {
            // ImageMagick reads PDF, PS and EPS with the ghostscript library (libgs, required by ImageMagick-libs), so the ghostscript programs aren't needed
            $persistent = ['ImageMagick-libs'];
            // The modules of DJVU and HEIC (also used for AVIF) are in their own packages
            if ($this->os instanceof OS\Fedora) {
                $persistent[] = 'ImageMagick-djvu';
                if ($this->os->getNumericVersion() >= 38) {
                    $persistent[] = 'ImageMagick-heic';
                }
            } elseif ($this->os instanceof OS\Posix\RHELLike\EnterpriseLinux) {
                $persistent[] = 'ImageMagick-djvu';
                if ($this->os->getNumericVersion() >= 10) {
                    $persistent[] = 'ImageMagick-heic';
                }
            }

            return new Packages(
                $persistent,
                ['ImageMagick-devel']
            );
        }
        if ($this->os instanceof OS\MacOS) {
            // ImageMagick reads PDF, PS and EPS with the gs program, and the imagemagick formula doesn't depend on ghostscript
            return new Packages(
                ['imagemagick', 'ghostscript']
            );
        }

        throw $this->createUnknownPackagesException();
    }
}
