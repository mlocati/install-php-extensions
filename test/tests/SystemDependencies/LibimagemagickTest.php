<?php

namespace IPE\Test\SystemDependencies;

use IPE\Extensions\imagick;
use IPE\Filesystem;
use IPE\Installer\State;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies\libimagemagick;
use IPE\Test\Support\DependencyInstallerTest\FakePackager;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class LibimagemagickTest extends TestCase
{
    /**
     * @return array<array{class-string<\IPE\OS\Posix>, int, list<string>, list<string>}>
     */
    public static function provideSystemPackagesCases()
    {
        $alpineFormats = ['imagemagick-heic', 'imagemagick-jpeg', 'imagemagick-jxl', 'imagemagick-raw', 'imagemagick-svg', 'imagemagick-tiff', 'imagemagick-webp'];
        $imageMagick6 = ['^libmagickwand-6.q16-[0-9]+$', '^libmagickcore-6.q16-[0-9]+-extra$'];
        $imageMagick7 = ['^libmagickwand-7.q16-[0-9]+$', '^libmagickcore-7.q16-[0-9]+-extra$'];

        return [
            [OS\Wolfi::class, 0, ['imagemagick-7'], ['imagemagick-7-dev']],
            [OS\Alpine::class, 318, ['imagemagick', 'libgomp'], ['imagemagick-dev']],
            [OS\Alpine::class, 319, array_merge(['imagemagick', 'libgomp'], $alpineFormats), ['imagemagick-dev']],
            [OS\Alpine::class, 322, array_merge(['imagemagick', 'libgomp'], $alpineFormats, ['imagemagick-openexr']), ['imagemagick-dev']],
            [OS\Alpine::class, 325, array_merge(['imagemagick', 'libgomp'], $alpineFormats, ['imagemagick-openexr', 'imagemagick-jp2']), ['imagemagick-dev']],
            [OS\Debian::class, OS\Debian::BOOKWORM, $imageMagick6, ['libmagickwand-dev']],
            [OS\Debian::class, OS\Debian::TRIXIE, $imageMagick7, ['libmagickwand-dev']],
            [OS\Ubuntu::class, OS\Ubuntu::TRUSTY, ['libmagickwand5', 'libmagickcore5-extra'], ['libmagickwand-dev']],
            [OS\Ubuntu::class, OS\Ubuntu::NOBLE, $imageMagick6, ['libmagickwand-dev']],
            [OS\Ubuntu::class, OS\Ubuntu::RESOLUTE, $imageMagick7, ['libmagickwand-dev']],
            [OS\AmazonLinux::class, 2023, ['ImageMagick-libs'], ['ImageMagick-devel']],
            [OS\Fedora::class, 37, ['ImageMagick-libs', 'ImageMagick-djvu'], ['ImageMagick-devel']],
            [OS\Fedora::class, 45, ['ImageMagick-libs', 'ImageMagick-djvu', 'ImageMagick-heic'], ['ImageMagick-devel']],
            [OS\AlmaLinux::class, 9, ['ImageMagick-libs', 'ImageMagick-djvu'], ['ImageMagick-devel']],
            [OS\AlmaLinux::class, 10, ['ImageMagick-libs', 'ImageMagick-djvu', 'ImageMagick-heic'], ['ImageMagick-devel']],
            [OS\MacOS::class, 0, ['imagemagick-full'], []],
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
        // imagick is compiled: the packager must not be asked
        $state = self::createState()->setExtensionSystemPackages(['xdebug' => 'php-xdebug']);
        $packages = (new libimagemagick(M::mock(PHPInfo::class), $os, new Values()))->getSystemPackages($state);
        self::assertSame($persistent, $packages->getPersistent());
        self::assertSame($volatile, $packages->getVolatile());
    }

    /**
     * @return array<array{int, list<non-empty-string>, list<non-empty-string>, bool}> the version of Enterprise Linux, the installed packages, the packages added by the imagick package, and if the ImageMagick 7 of Remi is expected
     */
    public static function provideImagickSystemPackageCases()
    {
        return [
            [9, [], ['php74-php-pecl-imagick', 'ImageMagick7-libs'], true],
            [8, [], ['php85-php-pecl-imagick', 'ImageMagick7-libs'], true],
            [9, ['ImageMagick7-libs'], ['php74-php-pecl-imagick'], true],
            [9, [], ['php74-php-pecl-imagick-im6', 'ImageMagick-libs'], false],
            [9, ['ImageMagick7-libs'], ['php74-php-pecl-imagick-im6', 'ImageMagick-libs'], false],
            [9, ['ImageMagick-libs'], ['php-pecl-imagick'], false],
        ];
    }

    /**
     * @dataProvider provideImagickSystemPackageCases
     *
     * @param int $osVersion
     * @param list<non-empty-string> $installed
     * @param list<non-empty-string> $newPackages
     * @param bool $imageMagick7
     *
     * @return void
     */
    public function testImagickSystemPackageOnEnterpriseLinux($osVersion, array $installed, array $newPackages, $imageMagick7)
    {
        $os = M::mock(OS\AlmaLinux::class);
        $os->shouldReceive('getNumericVersion')->andReturn($osVersion);
        $os->shouldReceive('getSystemPackager')->andReturn(new FakePackager($os, $installed, ['imagick-package' => $newPackages]));
        $state = self::createState()->setExtensionSystemPackages([imagick::HANDLE => 'imagick-package']);
        $packages = (new libimagemagick(M::mock(PHPInfo::class), $os, new Values()))->getSystemPackages($state);
        if ($imageMagick7) {
            self::assertSame(['ImageMagick7-libs', 'ImageMagick7-djvu', 'ImageMagick7-heic'], $packages->getPersistent());
            self::assertSame([], $packages->getVolatile());
        } else {
            self::assertSame(['ImageMagick-libs', 'ImageMagick-djvu'], $packages->getPersistent());
            self::assertSame(['ImageMagick-devel'], $packages->getVolatile());
        }
    }

    /**
     * @return void
     */
    public function testImagickSystemPackageOnMacOS()
    {
        $state = self::createState()->setExtensionSystemPackages([imagick::HANDLE => 'shivammathur/extensions/imagick@8.5']);
        $packages = (new libimagemagick(M::mock(PHPInfo::class), M::mock(OS\MacOS::class), new Values()))->getSystemPackages($state);
        self::assertSame(['imagemagick'], $packages->getPersistent());
        self::assertSame([], $packages->getVolatile());
    }

    /**
     * @return \IPE\Installer\State
     */
    private static function createState()
    {
        return new State(M::mock(PHPInfo::class), M::mock(Filesystem::class));
    }
}
