<?php

namespace IPE\Test\Extensions;

use IPE\Extensions\imagick;
use IPE\OS;
use IPE\SystemDependencies\libimagemagick;
use IPE\SystemDependencies\libimagemagick7;
use IPE\Test\Support\DependencyInstallerTest\FakePackager;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class ImagickTest extends TestCase
{
    /**
     * @return list<array{int, list<string>, list<string>, string}> the version of Enterprise Linux, the installed packages, the packages that the extension package would add, and the expected system dependency
     */
    public static function provideEnterpriseLinuxCases()
    {
        return [
            // The imagick packages of Remi use its ImageMagick 7
            [9, [], ['php74-php-pecl-imagick', 'ImageMagick7-libs', 'libgs'], libimagemagick7::HANDLE],
            [8, [], ['php85-php-pecl-imagick', 'ImageMagick7-libs'], libimagemagick7::HANDLE],
            [9, ['ImageMagick7-libs'], ['php74-php-pecl-imagick'], libimagemagick7::HANDLE],
            // The -im6 variants (and the packages of EPEL) use the ImageMagick 6 of EPEL
            [9, [], ['php74-php-pecl-imagick-im6', 'ImageMagick-libs'], libimagemagick::HANDLE],
            [9, ['ImageMagick7-libs'], ['php74-php-pecl-imagick-im6', 'ImageMagick-libs'], libimagemagick::HANDLE],
            [9, ['ImageMagick-libs'], ['php-pecl-imagick'], libimagemagick::HANDLE],
        ];
    }

    /**
     * @dataProvider provideEnterpriseLinuxCases
     *
     * @param int $osVersion
     * @param list<non-empty-string> $installed
     * @param list<non-empty-string> $newPackages
     * @param string $expectedHandle
     *
     * @return void
     */
    public function testEnterpriseLinuxSystemPackage($osVersion, array $installed, array $newPackages, $expectedHandle)
    {
        $os = M::mock(OS\AlmaLinux::class);
        $os->shouldReceive('getNumericVersion')->andReturn($osVersion);
        $packager = new FakePackager($os, $installed, ['the-package' => $newPackages]);
        $os->shouldReceive('getSystemPackager')->andReturn($packager);
        $extension = new imagick(self::mockPHPInfo($os), $os);
        self::assertSame([$expectedHandle], $extension->getSystemDependenciesWithSystemPackage('the-package'));
    }

    /**
     * @return list<array{class-string<\IPE\OS\Posix>, int}>
     */
    public static function provideOtherSystems()
    {
        return [
            [OS\AlmaLinux::class, 10],
            [OS\Fedora::class, 44],
            [OS\Debian::class, OS\Debian::TRIXIE],
        ];
    }

    /**
     * @dataProvider provideOtherSystems
     *
     * @param class-string<\IPE\OS\Posix> $osClass
     * @param int $osVersion
     *
     * @return void
     */
    public function testOtherSystemsDontInspectThePackage($osClass, $osVersion)
    {
        $os = M::mock($osClass);
        self::assertInstanceOf(OS\Posix::class, $os);
        $os->shouldReceive('getNumericVersion')->andReturn($osVersion);
        $os->shouldNotReceive('getSystemPackager');
        $extension = new imagick(self::mockPHPInfo($os), $os);
        self::assertSame([libimagemagick::HANDLE], $extension->getSystemDependenciesWithSystemPackage('the-package'));
    }
}
