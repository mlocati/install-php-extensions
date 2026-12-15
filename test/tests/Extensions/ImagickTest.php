<?php

namespace IPE\Test\Extensions;

use IPE\Extensions\imagick;
use IPE\Filesystem;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies;
use IPE\SystemPackager\Homebrew;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class ImagickTest extends TestCase
{
    /**
     * @return void
     */
    public function testSameSystemDependenciesWithSystemPackage()
    {
        $extension = new imagick(M::mock(PHPInfo::class), M::mock(OS\Debian::class));
        $handles = [SystemDependencies\libimagemagick::HANDLE, SystemDependencies\libheif::HANDLE, SystemDependencies\ghostscript::HANDLE];
        self::assertSame($handles, $extension->getRequiredSystemDependencies('3.8.1', new Values()));
        self::assertSame($handles, $extension->getSystemDependenciesWithSystemPackage());
    }

    /**
     * @return void
     */
    public function testConfigureArguments()
    {
        $php = M::mock(PHPInfo::class);
        self::assertSame([], (new imagick($php, M::mock(OS\Debian::class)))->getConfigureArguments(self::createBuildContext()));
        $fs = M::mock(Filesystem::class);
        $fs->shouldReceive('resolveCommand')->with('brew')->andReturn('/opt/homebrew/bin/brew');
        $fs->shouldReceive('run')->once()->andReturn([0, "/opt/homebrew\n"]);
        $os = M::mock(OS\MacOS::class);
        $os->shouldReceive('getFilesystem')->andReturn($fs);
        $os->shouldReceive('getSystemPackager')->andReturn(new Homebrew($os));
        self::assertSame(['--with-imagick=/opt/homebrew/opt/imagemagick-full'], (new imagick($php, $os))->getConfigureArguments(self::createBuildContext()));
    }
}
