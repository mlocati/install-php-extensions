<?php

namespace IPE\Test\SystemDependencies;

use IPE\Installer\State;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies\libmemcached;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class LibmemcachedTest extends TestCase
{
    /**
     * @return array<array{class-string<\IPE\OS\Posix>, int, list<string>, list<string>}>
     */
    public static function provideSystemPackagesCases()
    {
        return [
            [OS\Alpine::class, 324, ['libmemcached-libs'], ['libmemcached-dev']],
            // Before Debian 11 the extensions link to libmemcachedutil too
            [OS\Debian::class, OS\Debian::BUSTER, ['^libmemcachedutil2(t64)?$'], ['libmemcached-dev']],
            [OS\Debian::class, OS\Debian::BULLSEYE, ['^libmemcached[0-9]+(t64)?$'], ['libmemcached-dev']],
            [OS\Debian::class, OS\Debian::TRIXIE, ['^libmemcached[0-9]+(t64)?$'], ['libmemcached-dev']],
            [OS\Ubuntu::class, OS\Ubuntu::FOCAL, ['^libmemcachedutil2(t64)?$'], ['libmemcached-dev']],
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
        $packages = (new libmemcached(M::mock(PHPInfo::class), $os, new Values()))->getSystemPackages(M::mock(State::class));
        self::assertSame($persistent, $packages->getPersistent());
        self::assertSame($volatile, $packages->getVolatile());
    }
}
