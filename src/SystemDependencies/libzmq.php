<?php

namespace IPE\SystemDependencies;

use IPE\Installer\State;
use IPE\OS;
use IPE\SystemDependency;
use IPE\SystemPackager\Packages;

final class libzmq extends SystemDependency
{
    /**
     * @public
     * @var string
     */
    const HANDLE = 'lib-zmq';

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
                ['libzmq'],
                ['zeromq-dev']
            );
        }
        if ($this->os instanceof OS\Posix\WolfiLike) {
            return new Packages(
                ['zeromq'],
                ['zeromq-dev']
            );
        }
        if ($this->os instanceof OS\Posix\DebianLike) {
            return new Packages(
                ['^libzmq([3-9]|[1-9][0-9]+)(t64)?$'],
                ['libzmq3-dev']
            );
        }
        if ($this->os instanceof OS\Posix\RHELLike) {
            return new Packages(
                ['zeromq'],
                ['zeromq-devel']
            );
        }
        if ($this->os instanceof OS\MacOS) {
            return new Packages(
                ['zeromq']
            );
        }

        throw $this->createUnknownPackagesException();
    }
}
