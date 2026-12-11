<?php

namespace IPE\Test\Extensions;

use IPE\Extensions\vips;
use IPE\OS;
use IPE\PHPInfo;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class VipsTest extends TestCase
{
    /**
     * @return array<array{class-string<\IPE\OS>, int, array<string, string>}> the operating system, its version, and the expected configure environment
     */
    public static function provideConfigureEnvironment()
    {
        return [
            [OS\Alpine::class, 324, []],
            [OS\Alpine::class, 325, ['CPPFLAGS' => '-Dvips_snprintf=g_snprintf']],
            [OS\Debian::class, 13, []],
        ];
    }

    /**
     * @dataProvider provideConfigureEnvironment
     *
     * @param class-string<\IPE\OS> $osClass
     * @param int $osVersion
     * @param array<string, string> $expected
     *
     * @return void
     */
    public function testConfigureEnvironment($osClass, $osVersion, array $expected)
    {
        $php = M::mock(PHPInfo::class);
        $os = M::mock($osClass);
        self::assertInstanceOf(OS::class, $os);
        $os->shouldReceive('getNumericVersion')->andReturn($osVersion);
        self::assertSame($expected, (new vips($php, $os))->getConfigureEnvironment(self::createBuildContext()));
    }
}
