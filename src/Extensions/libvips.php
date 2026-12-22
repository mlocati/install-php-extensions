<?php

namespace IPE\Extensions;

use IPE\Architecture;
use IPE\Exception;
use IPE\Extension;
use IPE\Option;
use IPE\OS;
use IPE\SystemDependencies;

/**
 * @see https://github.com/xenforo-ltd/php-libvips
 */
final class libvips extends Extension implements
    Extension\AvailableAsComposerPackage,
    Extension\DeclaresUnsupportedEnvironments,
    Extension\RequiresSystemDependencies
{
    /**
     * @public
     * @var string
     */
    const HANDLE = 'libvips';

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
        return ['8.1', '8.2', '8.3', '8.4', '8.5', '8.6'];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\DeclaresUnsupportedEnvironments::getUnsupportedEnvironments()
     */
    public static function getUnsupportedEnvironments()
    {
        return [
            'alpine3.14' => 'the vips library of this system is too old (8.12 or later is required)',
            'amzn' => "this system doesn't provide the vips library",
            'debian10..11' => 'the vips library of this system is too old (8.12 or later is required)',
        ];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension::getInstalledNames()
     */
    public static function getInstalledNames()
    {
        return ['libvips'];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\AvailableAsComposerPackage::getComposerPackageName()
     */
    public static function getComposerPackageName()
    {
        return 'xenforo/libvips';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\RequiresSystemDependencies::getRequiredSystemDependencies()
     *
     * @throws \IPE\Exception\IO
     * @throws \IPE\Exception\UnsupportedOS
     */
    public function getRequiredSystemDependencies($version, Option\Values $options)
    {
        if ($this->os instanceof OS\Alpine && $this->os->getNumericVersion() <= 316 && $this->php->getArchitecture()->getName() === Architecture::ARM64) {
            // The AV1 encoder of these versions overflows the small stack that musl gives to the threads of libvips
            throw new Exception\UnsupportedOS("libvips can't be installed on {$this->os->getDisplayName()} on ARM64: the AV1 encoder of this system makes PHP crash");
        }

        return [SystemDependencies\libvips::HANDLE];
    }
}
