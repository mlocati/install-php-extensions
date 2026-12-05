<?php

namespace IPE\Test\SystemDependencies;

use IPE\Installer\State;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies\libmaxminddb;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class LibmaxminddbTest extends TestCase
{
    /**
     * @return array<array{class-string<\IPE\OS\Posix>, int, list<string>, list<string>}>
     */
    public static function provideSystemPackagesCases()
    {
        return [
            // The package libmaxminddb contains just the mmdblookup tool where there is libmaxminddb-libs
            [OS\Alpine::class, 324, ['libmaxminddb-libs'], ['libmaxminddb-dev']],
            [OS\Alpine::class, 316, ['libmaxminddb-libs'], ['libmaxminddb-dev']],
            [OS\Alpine::class, 315, ['libmaxminddb'], ['libmaxminddb-dev']],
            [OS\Wolfi::class, 0, ['libmaxminddb-libs'], ['libmaxminddb-dev']],
            [OS\Debian::class, OS\Debian::BOOKWORM, ['^libmaxminddb[0-9]*$'], ['libmaxminddb-dev']],
            [OS\AlmaLinux::class, 10, ['libmaxminddb'], ['libmaxminddb-devel']],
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
        $packages = (new libmaxminddb(M::mock(PHPInfo::class), $os, new Values()))->getSystemPackages(M::mock(State::class));
        self::assertSame($persistent, $packages->getPersistent());
        self::assertSame($volatile, $packages->getVolatile());
    }
}
