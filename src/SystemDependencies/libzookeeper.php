<?php

namespace IPE\SystemDependencies;

use IPE\Installer\State;
use IPE\OS;
use IPE\SystemDependency\CompiledLibrary;
use IPE\SystemPackager\Packages;

/**
 * Alpine and the RHEL-like systems don't provide the C client of ZooKeeper, and compiling it requires Maven.
 */
final class libzookeeper extends CompiledLibrary
{
    /**
     * @public
     * @var string
     */
    const HANDLE = 'lib-zookeeper';

    /**
     * @internal
     * @var string
     */
    const VERSION = '3.9.7';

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
        if ($this->os instanceof OS\Posix\AlpineLike && $this->isInstalled()) {
            return new Packages();
        }
        if ($this->os instanceof OS\Alpine) {
            return new Packages(
                [],
                ['maven', 'automake', 'libtool', 'openjdk8']
            );
        }
        if ($this->os instanceof OS\Posix\WolfiLike) {
            return new Packages(
                [],
                // configure.ac needs pkg.m4, which is in pkgconf-dev
                ['maven', 'automake', 'libtool', 'openjdk-8-default-jdk', 'pkgconf-dev']
            );
        }
        if ($this->os instanceof OS\Posix\DebianLike) {
            return new Packages(
                ['^libzookeeper-mt2(t64)?$'],
                ['libzookeeper-mt-dev']
            );
        }
        if ($this->os instanceof OS\Posix\RHELLike) {
            if ($this->isInstalled()) {
                return new Packages();
            }

            return new Packages(
                [],
                ['automake', 'hostname', 'libtool', 'maven']
            );
        }
        if ($this->os instanceof OS\MacOS) {
            return new Packages(
                ['zookeeper']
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
        return ($this->os instanceof OS\Posix\AlpineLike || $this->os instanceof OS\Posix\RHELLike) && parent::needsCompilation();
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\SystemDependency\CompiledLibrary::isInstalled()
     */
    protected function isInstalled()
    {
        return $this->os->getFilesystem()->isFile('/usr/local/include/zookeeper/zookeeper.h');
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
        $version = self::VERSION;

        return "https://archive.apache.org/dist/zookeeper/zookeeper-{$version}/apache-zookeeper-{$version}.tar.gz";
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\SystemDependency\CompiledLibrary::build()
     */
    protected function build($sourceDirectory)
    {
        // With JDK 9+ this profile uses --release 8, which requires the ct.sym file that the headless JDKs of the RHEL-like systems don't include
        $this->runBuildStep('mvn', ['-pl', 'zookeeper-jute', '-P', '!jdk-release-flag', 'compile'], $sourceDirectory);
        $clientDirectory = "{$sourceDirectory}/zookeeper-client/zookeeper-client-c";
        $this->runBuildStep('autoreconf', ['-if'], $clientDirectory);
        $this->runBuildStep('./configure', ['--without-cppunit'], $clientDirectory);
        $this->runBuildStep($this->buildTools->getMake(), ['-j' . $this->getParallelJobs(), 'CFLAGS=' . $this->getCFlags() . ' -Wno-stringop-truncation -Wno-format-overflow'], $clientDirectory);
        $this->runBuildStep($this->buildTools->getMake(), ['install'], $clientDirectory);
    }
}
