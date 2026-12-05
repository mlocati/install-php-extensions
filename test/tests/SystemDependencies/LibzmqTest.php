<?php

namespace IPE\Test\SystemDependencies;

use IPE\Installer\State;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies\libzmq;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class LibzmqTest extends TestCase
{
    /**
     * @return array<array{class-string<\IPE\OS\Posix>, int, list<string>, list<string>}>
     */
    public static function provideSystemPackagesCases()
    {
        return [
            [OS\Alpine::class, 324, ['libzmq'], ['zeromq-dev']],
            [OS\Debian::class, OS\Debian::BOOKWORM, ['^libzmq([3-9]|[1-9][0-9]+)(t64)?$'], ['libzmq3-dev']],
            [OS\Ubuntu::class, OS\Ubuntu::FOCAL, ['^libzmq([3-9]|[1-9][0-9]+)(t64)?$'], ['libzmq3-dev']],
            [OS\Wolfi::class, 0, ['zeromq'], ['zeromq-dev']],
            [OS\AlmaLinux::class, 10, ['zeromq'], ['zeromq-devel']],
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
        $packages = (new libzmq(M::mock(PHPInfo::class), $os, new Values()))->getSystemPackages(M::mock(State::class));
        self::assertSame($persistent, $packages->getPersistent());
        self::assertSame($volatile, $packages->getVolatile());
    }

    /**
     * @return void
     */
    public function testDebianLikeRuntimePackageIsNotTheOldLibzmq1()
    {
        $os = M::mock(OS\Ubuntu::class);
        $os->shouldReceive('getNumericVersion')->andReturn(OS\Ubuntu::XENIAL);
        $persistent = (new libzmq(M::mock(PHPInfo::class), $os, new Values()))->getSystemPackages(M::mock(State::class))->getPersistent();
        self::assertCount(1, $persistent);
        $rx = '/' . $persistent[0] . '/';
        foreach (['libzmq3', 'libzmq5', 'libzmq5t64', 'libzmq10'] as $name) {
            self::assertSame(1, preg_match($rx, $name), $name);
        }
        foreach (['libzmq1', 'libzmq', 'libzmq3-dev', 'libzmq-dev'] as $name) {
            self::assertSame(0, preg_match($rx, $name), $name);
        }
    }
}
