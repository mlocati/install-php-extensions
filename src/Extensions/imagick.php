<?php

namespace IPE\Extensions;

use IPE\Extension;
use IPE\Option;
use IPE\OS;
use IPE\SystemDependencies;

final class imagick extends Extension implements
    Extension\AvailableAsComposerPackage,
    Extension\AvailableOnPECL,
    Extension\DeclaresConflicts,
    Extension\DeclaresDefaultVersion,
    Extension\RequiresSystemDependencies,
    Extension\RequiresSystemDependenciesWithSystemPackage
{
    /**
     * @public
     * @var string
     */
    const HANDLE = 'imagick';

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension::getHandle()
     */
    public static function getHandle()
    {
        return self::HANDLE;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension::getSupportedPHPVersions()
     */
    public static function getSupportedPHPVersions()
    {
        return ['5.5', '5.6', '7.0', '7.1', '7.2', '7.3', '7.4', '8.0', '8.1', '8.2', '8.3', '8.4', '8.5'];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension::getInstalledNames()
     */
    public static function getInstalledNames()
    {
        return ['imagick'];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\AvailableAsComposerPackage::getComposerPackageName()
     */
    public static function getComposerPackageName()
    {
        return 'imagick/imagick';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\AvailableOnPECL::getPECLHandle()
     */
    public static function getPECLHandle()
    {
        return 'imagick';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\AvailableOnPECL::getPECLCategory()
     */
    public static function getPECLCategory()
    {
        return 'Images';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\DeclaresDefaultVersion::getDefaultVersionRequirements()
     */
    public function getDefaultVersionRequirements()
    {
        return $this->php->getMajorMinorVersion() <= 505 ? '3.7.0' : '';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\RequiresSystemDependencies::getRequiredSystemDependencies()
     */
    public function getRequiredSystemDependencies($version, Option\Values $options)
    {
        return [SystemDependencies\libimagemagick::HANDLE];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\DeclaresConflicts::getConflictingExtensions()
     */
    public function getConflictingExtensions($version, $options = null)
    {
        return [gmagick::HANDLE => 'imagick refuses to be loaded together with gmagick'];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\RequiresSystemDependenciesWithSystemPackage::getSystemDependenciesWithSystemPackage()
     */
    public function getSystemDependenciesWithSystemPackage($packageInstallArgument)
    {
        // On Enterprise Linux 8 and 9, the imagick packages of Remi use its ImageMagick 7 (ImageMagick7-libs), not the ImageMagick 6 of EPEL (ImageMagick-libs)
        if ($this->os instanceof OS\Posix\RHELLike\EnterpriseLinux && $this->os->getNumericVersion() <= 9) {
            $packager = $this->os->getSystemPackager();
            $newPackages = $packager->expandPackageList([$packageInstallArgument]);
            if (isset($newPackages['ImageMagick7-libs']) || (!isset($newPackages['ImageMagick-libs']) && in_array('ImageMagick7-libs', $packager->listInstalledPackages(), true))) {
                return [SystemDependencies\libimagemagick7::HANDLE];
            }
        }

        // The packages of Debian, Ubuntu and Alpine don't install the ImageMagick modules for some formats (like SVG, and JPEG and TIFF on Alpine)
        return [SystemDependencies\libimagemagick::HANDLE];
    }
}
