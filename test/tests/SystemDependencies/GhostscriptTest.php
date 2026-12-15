<?php

namespace IPE\Test\SystemDependencies;

use IPE\Installer\State;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies\ghostscript;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class GhostscriptTest extends TestCase
{
    /**
     * @return array<array{class-string<\IPE\OS\Posix>, int, list<string>}>
     */
    public static function provideSystemPackagesCases()
    {
        return [
            [OS\Wolfi::class, 0, ['ghostscript', 'ghostscript-fonts']],
            [OS\Alpine::class, 309, ['ghostscript', 'ghostscript-fonts']],
            [OS\Debian::class, OS\Debian::BUSTER, ['ghostscript', 'gsfonts']],
            [OS\Debian::class, OS\Debian::BULLSEYE, ['ghostscript']],
            [OS\Ubuntu::class, OS\Ubuntu::FOCAL, ['ghostscript', 'gsfonts']],
            [OS\Ubuntu::class, OS\Ubuntu::JAMMY, ['ghostscript']],
            [OS\AlmaLinux::class, 9, ['ghostscript']],
            [OS\MacOS::class, 0, ['ghostscript']],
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
        $packages = (new ghostscript(M::mock(PHPInfo::class), $os, new Values()))->getSystemPackages(M::mock(State::class));
        self::assertSame($persistent, $packages->getPersistent());
        self::assertSame([], $packages->getVolatile());
    }
}
