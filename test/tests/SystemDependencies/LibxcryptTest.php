<?php

namespace IPE\Test\SystemDependencies;

use IPE\Filesystem;
use IPE\Filesystem\ArchiveExtractor;
use IPE\Filesystem\Downloader;
use IPE\Installer\BuildOptions;
use IPE\Installer\State;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies\libxcrypt;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class LibxcryptTest extends TestCase
{
    /**
     * @return array<array{class-string<\IPE\OS\Posix>, int, list<string>, list<string>}>
     */
    public static function provideSystemPackagesCases()
    {
        return [
            [OS\Debian::class, OS\Debian::TRIXIE, [], ['libcrypt-dev']],
            [OS\Ubuntu::class, OS\Ubuntu::NOBLE, [], ['libcrypt-dev']],
            [OS\Alpine::class, 324, [], []],
            [OS\Wolfi::class, 0, ['libxcrypt'], ['libxcrypt-dev']],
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
        $fs = M::mock(Filesystem::class)->shouldIgnoreMissing();
        $php = M::mock(PHPInfo::class);
        $os = M::mock($osClass);
        self::assertInstanceOf(OS\Posix::class, $os);
        $os->shouldReceive('getNumericVersion')->andReturn($osVersion);
        $os->shouldReceive('getFilesystem')->andReturn($fs);
        $packages = (new libxcrypt($php, $os, new Values(), M::mock(Downloader::class), M::mock(ArchiveExtractor::class), self::createBuildTools($php, $fs), new BuildOptions(), new \IPE\Logger()))->getSystemPackages(M::mock(State::class));
        self::assertSame($persistent, $packages->getPersistent());
        self::assertSame($volatile, $packages->getVolatile());
    }
}
