<?php

namespace IPE\Extensions;

use IPE\Extension;
use IPE\Filesystem\Command;
use IPE\Option;
use IPE\OS;
use IPE\SystemDependencies;

final class tensor extends Extension implements
    Extension\AvailableAsComposerPackage,
    Extension\AvailableOnPECL,
    Extension\DeclaresDefaultVersion,
    Extension\PatchesSourceCode,
    Extension\ProvidesConfigureEnvironment,
    Extension\RequiresSystemDependencies
{
    /**
     * @public
     * @var string
     */
    const HANDLE = 'tensor';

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
        return ['7.2', '7.3', '7.4', '8.0', '8.1', '8.2', '8.3', '8.4', '8.5'];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension::getInstalledNames()
     */
    public static function getInstalledNames()
    {
        return ['tensor'];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\AvailableAsComposerPackage::getComposerPackageName()
     */
    public static function getComposerPackageName()
    {
        return 'rubix/tensor_ext';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\AvailableOnPECL::getPECLHandle()
     */
    public static function getPECLHandle()
    {
        return 'tensor';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\AvailableOnPECL::getPECLCategory()
     */
    public static function getPECLCategory()
    {
        return 'Math';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\DeclaresDefaultVersion::getDefaultVersionRequirements()
     */
    public function getDefaultVersionRequirements()
    {
        $phpVersion = $this->php->getMajorMinorVersion();
        if ($phpVersion <= 703) {
            return '2.2.3';
        }
        if ($phpVersion <= 704) {
            return '3.0.5';
        }
        // 3.1.0 uses ZSTR_MAX_LEN, which is available since PHP 8.0.10
        if ($phpVersion <= 800 && version_compare($this->php->getBaseVersion(), '8.0.10') < 0) {
            return '3.0.5';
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
        return [SystemDependencies\liblapack::HANDLE];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\ProvidesConfigureEnvironment::getConfigureEnvironment()
     */
    public function getConfigureEnvironment(Extension\BuildContext $context)
    {
        $result = [];
        // On Debian Stretch and RHEL-like systems, /usr/include/cblas.h is missing or comes from another BLAS, and doesn't declare the OpenBLAS functions
        if ($this->os instanceof OS\Debian && $this->os->getNumericVersion() === OS\Debian::STRETCH) {
            $result['CPPFLAGS'] = '-I/usr/include/openblas';
        }
        if ($this->os instanceof OS\Posix\RHELLike) {
            $result['CPPFLAGS'] = '-I/usr/include/openblas';
        }
        // Since 4.0.0, config.m4 doesn't define ALPINE_LINUX on musl, so kernel/backtrace.c includes the missing execinfo.h
        if ($this->os instanceof OS\Alpine) {
            $result['CPPFLAGS'] = '-DALPINE_LINUX';
        }
        // config.m4 links to libgfortran, which the gcc formula of Homebrew installs in a subdirectory
        if ($this->os instanceof OS\MacOS) {
            $result['LDFLAGS'] = '-L' . $this->os->getSystemPackager()->getFormulaPrefix('gcc') . '/lib/gcc/current';
        }

        return $result;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\PatchesSourceCode::patchSourceCode()
     */
    public function patchSourceCode(Extension\BuildContext $context)
    {
        // config.m4 needs the unversioned libraries, but some systems only provide the versioned ones
        $script = 'for f in /usr/lib/liblapacke.so.3 /usr/lib/*/libblas.so.3; do if [ -f "$f" ] && [ ! -e "${f%.3}" ]; then ln -s "$f" "${f%.3}"; fi; done';
        $this->os->getFilesystem()->run(Command::raw($script));
    }
}
