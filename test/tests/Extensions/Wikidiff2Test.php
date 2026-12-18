<?php

namespace IPE\Test\Extensions;

use IPE\Exception;
use IPE\Extensions\wikidiff2;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class Wikidiff2Test extends TestCase
{
    /**
     * @return array<array{int, string}> the PHP version, and the expected default version requirements
     */
    public static function provideDefaultVersionRequirements()
    {
        return [
            [701, '1.13.0'],
            [702, '1.13.0'],
            [703, '1.14.1'],
            [801, '1.14.1'],
            [802, '*'],
            [805, '*'],
        ];
    }

    /**
     * @dataProvider provideDefaultVersionRequirements
     *
     * @param int $phpVersion
     * @param string $expected
     *
     * @return void
     */
    public function testDefaultVersionRequirements($phpVersion, $expected)
    {
        $php = M::mock(PHPInfo::class);
        $php->shouldReceive('getMajorMinorVersion')->andReturn($phpVersion);
        self::assertSame($expected, (new wikidiff2($php, M::mock(OS::class)))->getDefaultVersionRequirements());
    }

    /**
     * @return void
     */
    public function testVendorArchiveVersion()
    {
        $extension = new wikidiff2(M::mock(PHPInfo::class), M::mock(OS::class));
        self::assertSame('1.14.1', $extension->getVendorArchiveVersion('1.14.1', new Values()));
        $this->expectException(Exception\UnsupportedExtension::class);
        $extension->getVendorArchiveVersion('', new Values());
    }
}
