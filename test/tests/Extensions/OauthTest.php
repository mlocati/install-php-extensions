<?php

namespace IPE\Test\Extensions;

use IPE\Extensions\oauth;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class OauthTest extends TestCase
{
    /**
     * @return array<array{int, string, list<string>}> the PHP version, the version of the extension, and the expected system dependencies
     */
    public static function provideSystemDependencies()
    {
        return [
            [704, '2.0.7', [SystemDependencies\libpcre::HANDLE]],
            [800, '2.0.7', [SystemDependencies\libpcre::HANDLE]],
            [704, '2.0.8', []],
            [800, '2.0.9', []],
            [800, '', []],
            [506, '1.2.3', []],
        ];
    }

    /**
     * @dataProvider provideSystemDependencies
     *
     * @param int $phpVersion
     * @param string $version
     * @param list<string> $expected
     *
     * @return void
     */
    public function testSystemDependencies($phpVersion, $version, array $expected)
    {
        $php = M::mock(PHPInfo::class);
        $php->shouldReceive('getMajorMinorVersion')->andReturn($phpVersion);
        self::assertSame($expected, (new oauth($php, M::mock(OS\Debian::class)))->getRequiredSystemDependencies($version, new Values()));
    }
}
