<?php

namespace IPE\Test\Extensions;

use IPE\Extensions\judy;
use IPE\Filesystem;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies\libjudy;
use IPE\SystemPackager\Homebrew;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class JudyTest extends TestCase
{
    /**
     * @return void
     */
    public function testConfigureArguments()
    {
        $php = M::mock(PHPInfo::class);
        self::assertSame([], (new judy($php, M::mock(OS\Debian::class)))->getConfigureArguments(self::createBuildContext()));
        $fs = M::mock(Filesystem::class);
        $fs->shouldReceive('resolveCommand')->with('brew')->andReturn('/opt/homebrew/bin/brew');
        $fs->shouldReceive('run')->once()->andReturn([0, "/opt/homebrew\n"]);
        $os = M::mock(OS\MacOS::class);
        $os->shouldReceive('getFilesystem')->andReturn($fs);
        $os->shouldReceive('getSystemPackager')->andReturn(new Homebrew($os));
        self::assertSame(['--with-judy=/opt/homebrew/opt/judy'], (new judy($php, $os))->getConfigureArguments(self::createBuildContext()));
    }

    /**
     * @return void
     */
    public function testSystemDependencies()
    {
        $php = M::mock(PHPInfo::class);
        $alpine = new judy($php, M::mock(OS\Alpine::class));
        self::assertSame([libjudy::HANDLE], $alpine->getRequiredSystemDependencies('2.5.2', new Values()));
        self::assertSame([], $alpine->getRequiredSystemDependencies('2.6.0', new Values()));
        self::assertSame([], $alpine->getRequiredSystemDependencies('', new Values()));
        self::assertSame([libjudy::HANDLE], (new judy($php, M::mock(OS\MacOS::class)))->getRequiredSystemDependencies('', new Values()));
    }
}
