<?php

namespace IPE\Test\SystemDependencies;

use IPE\Exception;
use IPE\Filesystem;
use IPE\Installer\State;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies\libimagemagick;
use IPE\SystemDependencies\libimagemagick7;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class LibimagemagickTest extends TestCase
{
    /**
     * @param class-string<\IPE\OS\Posix> $class
     * @param int $version
     *
     * @return \IPE\OS\Posix
     */
    private static function createOS($class, $version)
    {
        $os = M::mock($class);
        self::assertInstanceOf(OS\Posix::class, $os);
        $os->shouldReceive('getNumericVersion')->andReturn($version);
        $os->shouldReceive('getDisplayName')->andReturn('Test OS');

        return $os;
    }

    /**
     * @return \IPE\Installer\State
     */
    private static function createState()
    {
        return new State(M::mock(PHPInfo::class), M::mock(Filesystem::class));
    }

    /**
     * @return void
     */
    public function testMacOSInstallsGhostscript()
    {
        $packages = (new libimagemagick(M::mock(PHPInfo::class), self::createOS(OS\MacOS::class, 15), new Values()))->getSystemPackages(self::createState());
        self::assertSame(['imagemagick', 'ghostscript'], $packages->getPersistent());
        self::assertSame([], $packages->getVolatile());
    }

    /**
     * @return list<array{class-string<\IPE\OS\Posix>, int}>
     */
    public static function provideImageMagick7OfRemi()
    {
        return [
            [OS\AlmaLinux::class, 8],
            [OS\RockyLinux::class, 9],
        ];
    }

    /**
     * @dataProvider provideImageMagick7OfRemi
     *
     * @param class-string<\IPE\OS\Posix> $osClass
     * @param int $osVersion
     *
     * @return void
     */
    public function testImageMagick7OfRemi($osClass, $osVersion)
    {
        $packages = (new libimagemagick7(M::mock(PHPInfo::class), self::createOS($osClass, $osVersion), new Values()))->getSystemPackages(self::createState());
        self::assertSame(['ImageMagick7-libs', 'ImageMagick7-djvu', 'ImageMagick7-heic'], $packages->getPersistent());
        self::assertSame([], $packages->getVolatile());
    }

    /**
     * @return list<array{class-string<\IPE\OS\Posix>, int}>
     */
    public static function provideWithoutImageMagick7OfRemi()
    {
        return [
            [OS\AlmaLinux::class, 10],
            [OS\Fedora::class, 44],
            [OS\Debian::class, OS\Debian::TRIXIE],
        ];
    }

    /**
     * @dataProvider provideWithoutImageMagick7OfRemi
     *
     * @param class-string<\IPE\OS\Posix> $osClass
     * @param int $osVersion
     *
     * @return void
     */
    public function testWithoutImageMagick7OfRemi($osClass, $osVersion)
    {
        $this->expectException(Exception\UnsupportedOS::class);
        $this->expectExceptionMessage("Test OS doesn't provide lib-imagemagick7");
        (new libimagemagick7(M::mock(PHPInfo::class), self::createOS($osClass, $osVersion), new Values()))->getSystemPackages(self::createState());
    }
}
