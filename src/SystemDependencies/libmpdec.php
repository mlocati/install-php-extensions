<?php

namespace IPE\SystemDependencies;

use IPE\Installer\State;
use IPE\OS;
use IPE\SystemDependency\CompiledLibrary;
use IPE\SystemPackager\Packages;

/**
 * Alpine and Debian 12+ do not provide mpdecimal.
 */
final class libmpdec extends CompiledLibrary
{
    /**
     * @public
     * @var string
     */
    const HANDLE = 'lib-mpdec';

    /**
     * @internal
     * @var string
     */
    const VERSION = '4.0.1';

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
            return new Packages();
        }
        if ($this->os instanceof OS\Debian) {
            if ($this->os->getNumericVersion() <= OS\Debian::BULLSEYE) {
                return new Packages(
                    ['^libmpdec[0-9]*$'],
                    ['libmpdec-dev']
                );
            }

            return new Packages();
        }
        if ($this->os instanceof OS\Ubuntu) {
            // Ubuntu 24.04 doesn't provide libmpdec
            if ($this->os->getNumericVersion() <= OS\Ubuntu::JAMMY) {
                return new Packages(
                    ['^libmpdec[0-9]*$'],
                    ['libmpdec-dev']
                );
            }

            return new Packages();
        }
        if ($this->os instanceof OS\Posix\RHELLike) {
            return new Packages(
                ['mpdecimal'],
                ['mpdecimal-devel']
            );
        }
        if ($this->os instanceof OS\MacOS) {
            return new Packages(
                ['mpdecimal']
            );
        }

        throw $this->createUnknownPackagesException();
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\SystemDependency\CompiledLibrary::needsCompilation()
     */
    protected function needsCompilation()
    {
        if ($this->os instanceof OS\Debian && $this->os->getNumericVersion() <= OS\Debian::BULLSEYE) {
            return false;
        }
        if ($this->os instanceof OS\Ubuntu && $this->os->getNumericVersion() <= OS\Ubuntu::JAMMY) {
            return false;
        }
        if ($this->os instanceof OS\Posix\RHELLike || $this->os instanceof OS\MacOS) {
            return false;
        }

        return parent::needsCompilation();
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\SystemDependency\CompiledLibrary::isInstalled()
     */
    protected function isInstalled()
    {
        $fs = $this->os->getFilesystem();

        return $fs->isFile('/usr/local/lib/libmpdec.so') || $fs->isFile('/usr/lib/libmpdec.so');
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\SystemDependency\CompiledLibrary::getBuildDependencies()
     */
    protected function getBuildDependencies()
    {
        return [];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\SystemDependency\CompiledLibrary::getCompiledVersion()
     */
    public function getCompiledVersion()
    {
        return self::VERSION;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\SystemDependency\CompiledLibrary::getSourceURL()
     */
    protected function getSourceURL()
    {
        return 'https://www.bytereef.org/software/mpdecimal/releases/mpdecimal-' . self::VERSION . '.tar.gz';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\SystemDependency\CompiledLibrary::build()
     */
    protected function build($sourceDirectory)
    {
        $this->runBuildStep('./configure', ['--disable-cxx'], $sourceDirectory);
        $this->runBuildStep($this->buildTools->getMake(), ['-j' . $this->getParallelJobs()], $sourceDirectory);
        $this->runBuildStep($this->buildTools->getMake(), ['install'], $sourceDirectory);
    }
}
