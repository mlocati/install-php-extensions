<?php

namespace IPE\Test\Extensions;

use IPE\Extensions\nsq;
use IPE\Filesystem;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies;
use IPE\SystemPackager\Homebrew;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class NsqTest extends TestCase
{
    /**
     * @return void
     */
    public function testConfigureArguments()
    {
        $php = M::mock(PHPInfo::class);
        self::assertSame([], (new nsq($php, M::mock(OS\Debian::class)))->getConfigureArguments(self::createBuildContext()));
        $fs = M::mock(Filesystem::class);
        $fs->shouldReceive('resolveCommand')->with('brew')->andReturn('/opt/homebrew/bin/brew');
        $fs->shouldReceive('run')->once()->andReturn([0, "/opt/homebrew\n"]);
        $os = M::mock(OS\MacOS::class);
        $os->shouldReceive('getFilesystem')->andReturn($fs);
        $os->shouldReceive('getSystemPackager')->andReturn(new Homebrew($os));
        self::assertSame(['--with-libevent-path=/opt/homebrew/opt/libevent'], (new nsq($php, $os))->getConfigureArguments(self::createBuildContext()));
    }

    /**
     * @return void
     */
    public function testSystemDependencies()
    {
        $php = M::mock(PHPInfo::class);
        self::assertSame([SystemDependencies\libevent::HANDLE], (new nsq($php, M::mock(OS\Debian::class)))->getRequiredSystemDependencies('', new Values()));
    }
}
