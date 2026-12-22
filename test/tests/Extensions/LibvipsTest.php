<?php

namespace IPE\Test\Extensions;

use IPE\Architecture;
use IPE\Exception;
use IPE\Extensions\libvips;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class LibvipsTest extends TestCase
{
    /**
     * @param class-string<\IPE\OS> $osClass
     * @param int $osVersion
     * @param non-empty-string $machine
     *
     * @return \IPE\Extensions\libvips
     */
    private static function createExtension($osClass, $osVersion, $machine)
    {
        $php = M::mock(PHPInfo::class);
        $php->shouldReceive('getArchitecture')->andReturn(new Architecture($machine));
        $os = M::mock($osClass);
        self::assertInstanceOf(OS::class, $os);
        $os->shouldReceive('getNumericVersion')->andReturn($osVersion);
        $os->shouldReceive('getDisplayName')->andReturn('the system');

        return new libvips($php, $os);
    }

    /**
     * @return array<array{class-string<\IPE\OS>, int, non-empty-string}> the operating system, its version, and the architecture
     */
    public static function provideSupportedSystems()
    {
        return [
            [OS\Alpine::class, 315, 'x86_64'],
            [OS\Alpine::class, 316, 'x86_64'],
            [OS\Alpine::class, 317, 'aarch64'],
            [OS\Debian::class, 13, 'aarch64'],
        ];
    }

    /**
     * @dataProvider provideSupportedSystems
     *
     * @param class-string<\IPE\OS> $osClass
     * @param int $osVersion
     * @param non-empty-string $machine
     *
     * @return void
     */
    public function testSupportedSystems($osClass, $osVersion, $machine)
    {
        self::assertSame([SystemDependencies\libvips::HANDLE], self::createExtension($osClass, $osVersion, $machine)->getRequiredSystemDependencies('0.1.1', new Values()));
    }

    /**
     * @return void
     */
    public function testOldAlpineOnARM64()
    {
        $this->expectException(Exception\UnsupportedOS::class);
        self::createExtension(OS\Alpine::class, 316, 'aarch64')->getRequiredSystemDependencies('0.1.1', new Values());
    }
}
