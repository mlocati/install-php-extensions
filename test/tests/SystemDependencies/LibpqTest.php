<?php

namespace IPE\Test\SystemDependencies;

use IPE\Installer\State;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies\libpq;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class LibpqTest extends TestCase
{
    /**
     * @return array<array{class-string<\IPE\OS\Posix>, int, list<string>, list<string>}>
     */
    public static function provideSystemPackagesCases()
    {
        return [
            // postgresql-dev provides the headers before Alpine 3.15 (it pulls in clang and llvm), and libpq-dev since then: the library is always libpq
            [OS\Alpine::class, 324, ['libpq'], ['libpq-dev']],
            [OS\Alpine::class, 315, ['libpq'], ['libpq-dev']],
            [OS\Alpine::class, 314, ['libpq'], ['postgresql-dev']],
            [OS\Alpine::class, 313, ['libpq'], ['postgresql-dev']],
            [OS\Debian::class, OS\Debian::BOOKWORM, ['libpq5'], ['libpq-dev']],
            [OS\AlmaLinux::class, 10, ['libpq'], ['libpq-devel']],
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
        $packages = (new libpq(M::mock(PHPInfo::class), $os, new Values()))->getSystemPackages(M::mock(State::class));
        self::assertSame($persistent, $packages->getPersistent());
        self::assertSame($volatile, $packages->getVolatile());
    }
}
