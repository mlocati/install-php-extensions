<?php

namespace IPE\Test\SystemDependencies;

use IPE\Installer\State;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies\libheif;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class LibheifTest extends TestCase
{
    /**
     * @return array<array{class-string<\IPE\OS\Posix>, int, list<string>}>
     */
    public static function provideSystemPackagesCases()
    {
        return [
            [OS\Wolfi::class, 0, []],
            [OS\Alpine::class, 323, []],
            [OS\Alpine::class, 324, ['libheif-aom', 'libheif-x265']],
            [OS\Debian::class, OS\Debian::BOOKWORM, []],
            [OS\Debian::class, OS\Debian::TRIXIE, ['libheif-plugin-aomenc', 'libheif-plugin-x265']],
            [OS\Ubuntu::class, OS\Ubuntu::JAMMY, []],
            [OS\Ubuntu::class, OS\Ubuntu::NOBLE, ['libheif-plugin-aomenc', 'libheif-plugin-libde265', 'libheif-plugin-x265']],
            [OS\AlmaLinux::class, 10, []],
            [OS\MacOS::class, 0, []],
        ];
    }

    /**
     * @dataProvider provideSystemPackagesCases
     *
     * @param class-string<\IPE\OS\Posix> $osClass
     * @param int $osVersion
     * @param list<string> $persistent
     *
     * @return void
     */
    public function testSystemPackages($osClass, $osVersion, array $persistent)
    {
        $os = M::mock($osClass);
        self::assertInstanceOf(OS\Posix::class, $os);
        $os->shouldReceive('getNumericVersion')->andReturn($osVersion);
        $packages = (new libheif(M::mock(PHPInfo::class), $os, new Values()))->getSystemPackages(M::mock(State::class));
        self::assertSame($persistent, $packages->getPersistent());
        self::assertSame([], $packages->getVolatile());
    }
}
