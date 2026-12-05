<?php

namespace IPE\Extensions;

use IPE\Extension;
use IPE\Option;
use IPE\OS;
use IPE\SystemDependencies;

final class imap extends Extension implements
    Extension\BundledInPHPSource,
    Extension\AvailableOnPECL,
    Extension\DeclaresConflicts,
    Extension\DeclaresUnsupportedEnvironments,
    Extension\RequiresSystemDependencies,
    Extension\ProvidesConfigureArguments
{
    /**
     * @public
     * @var string
     */
    const HANDLE = 'imap';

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
     * @see \IPE\Extension\DeclaresUnsupportedEnvironments::getUnsupportedEnvironments()
     */
    public static function getUnsupportedEnvironments()
    {
        return [
            'amzn' => "this system doesn't provide the c-client library",
            'el9..10' => "this system doesn't provide the c-client library",
            'fedora' => "this system doesn't provide the c-client library",
            'wolfilike' => "this system doesn't provide the c-client library",
        ];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension::getInstalledNames()
     */
    public static function getInstalledNames()
    {
        return [
            'imap',
        ];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\DeclaresConflicts::getConflictingExtensions()
     */
    public function getConflictingExtensions($version, $options = null)
    {
        if ($this->os instanceof OS\Alpine) {
            return [recode::HANDLE => 'on Alpine the second one to be loaded fails'];
        }

        return [];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\BundledInPHPSource::getPHPSourceExtDirectoryName()
     */
    public static function getPHPSourceExtDirectoryName()
    {
        return 'imap';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\BundledInPHPSource::getBundledPHPVersions()
     */
    public static function getBundledPHPVersions()
    {
        return '<8.4';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\AvailableOnPECL::getPECLHandle()
     */
    public static function getPECLHandle()
    {
        return 'imap';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\AvailableOnPECL::getPECLCategory()
     */
    public static function getPECLCategory()
    {
        return 'Mail';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\RequiresSystemDependencies::getRequiredSystemDependencies()
     */
    public function getRequiredSystemDependencies($version, Option\Values $options)
    {
        return [SystemDependencies\libcclient::HANDLE];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\ProvidesConfigureArguments::getConfigureArguments()
     */
    public function getConfigureArguments(Extension\BuildContext $context)
    {
        if ($this->os instanceof OS\Alpine) {
            return ['--without-kerberos', '--with-imap-ssl', '--with-libdir=lib'];
        }
        if ($this->os instanceof OS\Posix\DebianLike) {
            // libc-client is not in the multiarch directory
            return ['--with-kerberos', '--with-imap-ssl', '--with-libdir=lib'];
        }
        if ($this->os instanceof OS\Posix\RHELLike) {
            // libc-client is in lib64, the libdir of PHP that the compiler passes
            return ['--with-kerberos', '--with-imap-ssl'];
        }
        if ($this->os instanceof OS\MacOS) {
            // configure looks for c-client only in /usr/local and /usr
            return ['--with-imap=' . $this->os->getSystemPackager()->getFormulaPrefix('imap-uw'), '--with-kerberos', '--with-imap-ssl'];
        }

        throw $this->createUnknownOSException();
    }
}
