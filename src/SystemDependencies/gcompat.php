<?php

namespace IPE\SystemDependencies;

use IPE\Installer\State;
use IPE\OS;
use IPE\SystemDependency;
use IPE\SystemPackager\Packages;

/**
 * The compatibility layer needed to load libraries built for glibc on systems using musl.
 */
final class gcompat extends SystemDependency
{
    /**
     * @public
     * @var string
     */
    const HANDLE = 'gcompat';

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
        if ($this->os instanceof OS\Alpine) {
            return new Packages(
                ['gcompat']
            );
        }
        if ($this->os instanceof OS\Posix\WolfiLike || $this->os instanceof OS\Posix\DebianLike || $this->os instanceof OS\Posix\RHELLike || $this->os instanceof OS\MacOS) {
            // They don't use musl
            return new Packages();
        }

        throw $this->createUnknownPackagesException();
    }
}
