<?php

namespace IPE\SystemDependencies;

use IPE\Installer\State;
use IPE\OS;
use IPE\SystemDependency;
use IPE\SystemPackager\Packages;

final class liblapack extends SystemDependency
{
    /**
     * @public
     * @var string
     */
    const HANDLE = 'lib-lapack';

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
        if ($this->os instanceof OS\Posix\WolfiLike) {
            // gfortran provides libgfortran.so, needed to link against libgfortran
            return new Packages(
                ['openblas', 'liblapack', 'libgfortran'],
                ['openblas-dev', 'gfortran']
            );
        }
        if ($this->os instanceof OS\Alpine) {
            $osVersion = $this->os->getNumericVersion();
            if ($osVersion >= 318) {
                return new Packages(
                    ['openblas'],
                    ['openblas-dev']
                );
            }
            // lapack is needed only to compile
            $persistent = ['openblas'];
            $volatile = ['lapack', 'lapack-dev', 'openblas-dev'];
            if ($osVersion <= 316) {
                $persistent[] = 'libexecinfo';
                $volatile[] = 'libexecinfo-dev';
            }
            if ($osVersion <= 310) {
                // openblas-dev ships some headers of lapack-dev
                $this->os->getSystemPackager()->setForceOverwrite(true);
            }

            return new Packages(
                $persistent,
                $volatile
            );
        }
        if ($this->os instanceof OS\Debian) {
            $osVersion = $this->os->getNumericVersion();
            // Just the Fortran runtime, not the compiler
            $volatile = ['liblapack-dev', 'libopenblas-dev', 'liblapacke-dev'];
            if ($osVersion <= OS\Debian::STRETCH) {
                return new Packages(
                    ['liblapacke', 'libgfortran3', 'libopenblas-base'],
                    array_merge($volatile, ['libgfortran-6-dev'])
                );
            }
            if ($osVersion <= OS\Debian::BUSTER) {
                return new Packages(
                    ['liblapacke', 'libgfortran5', 'libopenblas-base'],
                    array_merge($volatile, ['libgfortran-8-dev'])
                );
            }
            if ($osVersion <= OS\Debian::BULLSEYE) {
                return new Packages(
                    ['liblapacke', 'libgfortran5', 'libopenblas-base'],
                    array_merge($volatile, ['libgfortran-10-dev'])
                );
            }
            if ($osVersion <= OS\Debian::BOOKWORM) {
                return new Packages(
                    ['liblapacke', 'libgfortran5', 'libopenblas0'],
                    array_merge($volatile, ['libgfortran-12-dev'])
                );
            }

            return new Packages(
                ['liblapacke', 'libgfortran5', 'libopenblas0'],
                array_merge($volatile, ['libgfortran-14-dev'])
            );
        }
        if ($this->os instanceof OS\Ubuntu) {
            // gfortran pulls the libgfortran-dev of the default GCC, whose version changes in every release
            $volatile = ['liblapack-dev', 'libopenblas-dev', 'liblapacke-dev', 'gfortran'];
            if ($this->os->getNumericVersion() <= OS\Ubuntu::BIONIC) {
                return new Packages(
                    ['liblapacke', 'libopenblas-base'],
                    $volatile
                );
            }

            return new Packages(
                ['liblapacke', 'libopenblas0'],
                $volatile
            );
        }
        if ($this->os instanceof OS\Posix\RHELLike\EnterpriseLinux && $this->os->getNumericVersion() <= 8) {
            return new Packages(
                ['lapack', 'openblas', 'libgfortran'],
                ['lapack-devel', 'openblas-devel', 'gcc-gfortran']
            );
        }
        if ($this->os instanceof OS\Posix\RHELLike) {
            return new Packages(
                ['lapack', 'openblas-serial', 'libgfortran'],
                ['lapack-devel', 'openblas-devel', 'gcc-gfortran']
            );
        }
        if ($this->os instanceof OS\MacOS) {
            // openblas doesn't provide liblapacke
            return new Packages(
                ['openblas', 'lapack']
            );
        }

        throw $this->createUnknownPackagesException();
    }
}
