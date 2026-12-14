<?php

namespace IPE\Extensions;

use IPE\Architecture;
use IPE\Extension;
use IPE\Installer\BuildOptions;
use IPE\Option;
use IPE\OS;
use IPE\SystemDependencies;

final class grpc extends Extension implements
    Extension\AvailableOnPECL,
    Extension\DeclaresDefaultVersion,
    Extension\ProvidesMakeEnvironment,
    Extension\RequiresSystemDependencies
{
    /**
     * @public
     * @var string
     */
    const HANDLE = 'grpc';

    /**
     * Passed to make because config.m4 overwrites CFLAGS and CXXFLAGS.
     *
     * @var string
     */
    const WARNING_FLAGS = '-Wno-maybe-uninitialized -Wno-attributes -Wno-return-type';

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
        return ['grpc'];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\AvailableOnPECL::getPECLHandle()
     */
    public static function getPECLHandle()
    {
        return 'grpc';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\AvailableOnPECL::getPECLCategory()
     */
    public static function getPECLCategory()
    {
        return 'Networking';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\DeclaresDefaultVersion::getDefaultVersionRequirements()
     */
    public function getDefaultVersionRequirements()
    {
        if ($this->php->getMajorMinorVersion() <= 506) {
            return '1.33.1';
        }
        if ($this->os instanceof OS\Debian) {
            $osVersion = $this->os->getNumericVersion();
            if ($osVersion <= OS\Debian::JESSIE) {
                return '1.46.3';
            }
            if ($osVersion <= OS\Debian::STRETCH) {
                // Newer versions require GCC 7
                return '1.52.1';
            }

            // Newer versions require GCC 10
            return $osVersion <= OS\Debian::BUSTER ? '1.84.0' : '';
        }
        if ($this->os instanceof OS\Ubuntu) {
            $osVersion = $this->os->getNumericVersion();
            if ($osVersion <= OS\Ubuntu::XENIAL) {
                // Ubuntu 16.04 has GCC 5: let's use the version that works with the GCC 4.9 of Debian 8
                return '1.46.3';
            }

            // Newer versions require GCC 10
            return $osVersion <= OS\Ubuntu::FOCAL ? '1.84.0' : '';
        }
        if ($this->os instanceof OS\Alpine) {
            $osVersion = $this->os->getNumericVersion();
            if ($osVersion <= 308) {
                // Newer versions require GCC 7
                return '1.52.1';
            }
            if ($osVersion <= 310) {
                // Newer versions require GCC 10
                return '1.84.0';
            }
            if ($osVersion <= 312) {
                // Newer versions crash the compiler
                return '1.80.0';
            }
            if ($osVersion <= 313) {
                // Newer versions crash the compiler
                return '1.70.0';
            }
        }
        if ($this->os instanceof OS\Posix\RHELLike\EnterpriseLinux && $this->os->getNumericVersion() <= 8) {
            // Newer versions require GCC 10
            return '1.84.0';
        }

        return '';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\RequiresSystemDependencies::getRequiredSystemDependencies()
     */
    public function getRequiredSystemDependencies($version, Option\Values $options)
    {
        if ($this->os instanceof OS\MacOS) {
            return [SystemDependencies\libstdcxx::HANDLE, SystemDependencies\libzlib::HANDLE];
        }

        return [SystemDependencies\libstdcxx::HANDLE, SystemDependencies\libzlib::HANDLE, SystemDependencies\linuxheaders::HANDLE];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\ProvidesMakeEnvironment::getMakeEnvironment()
     */
    public function getMakeEnvironment(Extension\BuildContext $context)
    {
        $cFlags = self::WARNING_FLAGS;
        $cxxFlags = self::WARNING_FLAGS;
        if (!self::isVersionAtLeast($context->getVersion(), '1.46.0')) {
            // config.m4 sets -Werror, and newer compilers have new warnings (for example, -Warray-parameter of GCC 11+ in boringssl)
            $cFlags .= ' -Wno-error';
        }
        if (!self::isVersionAtLeast($context->getVersion(), '1.52.0')) {
            // The bundled abseil uses uint8_t and std::numeric_limits without including their headers, and GCC 13+ doesn't include them implicitly anymore
            $cxxFlags .= ' -include cstdint -include limits';
        }
        if (self::isVersionAtLeast($context->getVersion(), '1.85.0') && $this->os instanceof OS\Posix\RHELLike\EnterpriseLinux && $this->os->getNumericVersion() >= 10 && $this->php->getArchitecture()->getName() === Architecture::X64) {
            // EL 10 targets x86-64-v3, so __BMI2__ is defined and the bundled abseil includes <bmi2intrin.h>, which can't be included directly
            $cxxFlags .= ' -include x86gprintrin.h';
        }
        if ($this->os instanceof OS\Posix\WolfiLike) {
            // The GCC of Wolfi enables -fno-delete-null-pointer-checks, so the bundled abseil can't compare function addresses in constant expressions
            $cxxFlags .= ' -fdelete-null-pointer-checks';
        }
        if ($context->getBuildOptions()->getType() === BuildOptions::TYPE_OPTIMIZED) {
            // config.m4 adds -g, but the debug symbols are stripped anyway: generating them takes about a third of the compilation time (the generated code is the same)
            $cFlags .= ' -g0';
            $cxxFlags .= ' -g0';
        }

        return ['EXTRA_CFLAGS' => $cFlags, 'EXTRA_CXXFLAGS' => $cxxFlags];
    }
}
