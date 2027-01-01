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
    Extension\PatchesSourceCode,
    Extension\ProvidesConfigureArguments,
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
        return ['5.5', '5.6', '7.0', '7.1', '7.2', '7.3', '7.4', '8.0', '8.1', '8.2', '8.3', '8.4', '8.5', '8.6'];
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
        return self::getSystemDependencyHandles();
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\PatchesSourceCode::patchSourceCode()
     */
    public function patchSourceCode(Extension\BuildContext $context)
    {
        // Up to 3.8.1, php_imagick.h defines the version as @PACKAGE_VERSION@: the PECL archives replace it, the GitHub archives (used by Packagist) don't
        $fs = $this->os->getFilesystem();
        $file = "{$context->getSourceDirectory()}/php_imagick.h";
        if (!$fs->isFile($file)) {
            return;
        }
        $code = $fs->readFile($file);
        if (strpos($code, '@PACKAGE_VERSION@') !== false) {
            $fs->writeFile($file, str_replace('@PACKAGE_VERSION@', $context->getVersion(), $code));
        }
    }

    /**
     * {@inheritdoc}
     *
     * On macOS, configure wouldn't find imagemagick-full (it's keg-only), or it would find imagemagick.
     *
     * @see \IPE\Extension\ProvidesConfigureArguments::getConfigureArguments()
     */
    public function getConfigureArguments(Extension\BuildContext $context)
    {
        if ($this->os instanceof OS\MacOS) {
            return ['--with-imagick=' . $this->os->getSystemPackager()->getFormulaPrefix('imagemagick-full')];
        }

        return [];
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
    public function getSystemDependenciesWithSystemPackage()
    {
        // The packages of Debian, Ubuntu and Alpine don't install the ImageMagick modules for some formats (like SVG, and JPEG and TIFF on Alpine)
        return self::getSystemDependencyHandles();
    }

    /**
     * @return list<non-empty-string>
     */
    private static function getSystemDependencyHandles()
    {
        // ImageMagick uses Ghostscript for PDF, PS, EPS and its default fonts, and libheif for HEIC and AVIF
        return [SystemDependencies\libimagemagick::HANDLE, SystemDependencies\libheif::HANDLE, SystemDependencies\ghostscript::HANDLE];
    }
}
