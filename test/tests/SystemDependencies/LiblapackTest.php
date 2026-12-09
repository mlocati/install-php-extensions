<?php

namespace IPE\Test\SystemDependencies;

use IPE\Installer\State;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies\liblapack;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class LiblapackTest extends TestCase
{
    /**
     * @return array<array{class-string<\IPE\OS\Posix>, int, list<string>, list<string>}>
     */
    public static function provideSystemPackagesCases()
    {
        return [
            [OS\Alpine::class, 324, ['openblas'], ['openblas-dev']],
            [OS\Alpine::class, 318, ['openblas'], ['openblas-dev']],
            [OS\Alpine::class, 317, ['openblas'], ['lapack', 'lapack-dev', 'openblas-dev']],
            [OS\Alpine::class, 316, ['openblas', 'libexecinfo'], ['lapack', 'lapack-dev', 'openblas-dev', 'libexecinfo-dev']],
            // At runtime Debian needs the library of Fortran, not its compiler
            [OS\Debian::class, OS\Debian::STRETCH, ['liblapacke', 'libgfortran3', 'libopenblas-base'], ['liblapack-dev', 'libopenblas-dev', 'liblapacke-dev', 'libgfortran-6-dev']],
            [OS\Debian::class, OS\Debian::BUSTER, ['liblapacke', 'libgfortran5', 'libopenblas-base'], ['liblapack-dev', 'libopenblas-dev', 'liblapacke-dev', 'libgfortran-8-dev']],
            [OS\Debian::class, OS\Debian::BULLSEYE, ['liblapacke', 'libgfortran5', 'libopenblas-base'], ['liblapack-dev', 'libopenblas-dev', 'liblapacke-dev', 'libgfortran-10-dev']],
            [OS\Debian::class, OS\Debian::BOOKWORM, ['liblapacke', 'libgfortran5', 'libopenblas0'], ['liblapack-dev', 'libopenblas-dev', 'liblapacke-dev', 'libgfortran-12-dev']],
            [OS\Debian::class, OS\Debian::TRIXIE, ['liblapacke', 'libgfortran5', 'libopenblas0'], ['liblapack-dev', 'libopenblas-dev', 'liblapacke-dev', 'libgfortran-14-dev']],
        ];
    }

    /**
     * @dataProvider provideSystemPackagesCases
     *
     * @param class-string<\IPE\OS\Posix> $osClass
     * @param int $osVersion
     * @param list<string> $persistent
     * @param list<string> $volatile
     *
     * @return void
     */
    public function testSystemPackages($osClass, $osVersion, array $persistent, array $volatile)
    {
        $os = M::mock($osClass);
        self::assertInstanceOf(OS\Posix::class, $os);
        $os->shouldReceive('getNumericVersion')->andReturn($osVersion);
        $packages = (new liblapack(M::mock(PHPInfo::class), $os, new Values()))->getSystemPackages(M::mock(State::class));
        self::assertSame($persistent, $packages->getPersistent());
        self::assertSame($volatile, $packages->getVolatile());
    }
}
