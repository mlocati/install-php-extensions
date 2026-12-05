<?php

namespace IPE\Test\SystemDependencies;

use IPE\Installer\State;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies\libpcre;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class LibpcreTest extends TestCase
{
    /**
     * @return array<array{class-string<\IPE\OS\Posix>, int, list<string>, list<string>}>
     */
    public static function provideSystemPackagesCases()
    {
        return [
            // The extensions that require it use the PCRE of PHP, so they need only the headers to compile
            [OS\Alpine::class, 324, [], ['pcre-dev']],
            [OS\Alpine::class, 316, [], ['pcre-dev']],
            [OS\Debian::class, OS\Debian::BOOKWORM, [], ['libpcre3-dev']],
            [OS\Debian::class, OS\Debian::TRIXIE, [], ['libpcre2-dev']],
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
        $packages = (new libpcre(M::mock(PHPInfo::class), $os, new Values()))->getSystemPackages(M::mock(State::class));
        self::assertSame($persistent, $packages->getPersistent());
        self::assertSame($volatile, $packages->getVolatile());
    }
}
