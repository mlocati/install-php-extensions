<?php

namespace IPE\Test\SystemDependency;

use IPE\Filesystem;
use IPE\Filesystem\ArchiveExtractor;
use IPE\Filesystem\Command;
use IPE\Filesystem\Downloader;
use IPE\Filesystem\VolatileDirectory;
use IPE\Installer\BuildOptions;
use IPE\Installer\State;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\Test\Support\SystemDependencyTest\FakeCompiledLibrary;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class CompiledLibraryTest extends TestCase
{
    /**
     * @return array<array{string, list<list<string>>}>
     */
    public static function provideBuildTypes()
    {
        return [
            [BuildOptions::TYPE_OPTIMIZED, [['--strip-all', '/usr/local/lib/libnew.so.1.0.0'], ['--strip-all', '/usr/local/lib/libupdated.so.3']]],
            [BuildOptions::TYPE_WITH_SYMBOLS, []],
            [BuildOptions::TYPE_DEBUG, []],
        ];
    }

    /**
     * @dataProvider provideBuildTypes
     *
     * @param string $buildType
     * @param list<list<string>> $expectedStrips
     *
     * @return void
     */
    public function testStripTheInstalledLibraries($buildType, array $expectedStrips)
    {
        $strips = [];
        $fs = M::mock(Filesystem::class)->shouldIgnoreMissing();
        $fs->shouldReceive('resolveCommand')->with('strip')->andReturn('/usr/bin/strip');
        $fs->shouldReceive('isDirectory')->andReturnUsing(static function ($path) {
            return $path === '/usr/local/lib';
        });
        $fs->shouldReceive('listDirectoryContents')->with('/usr/local/lib')->andReturn(['libold.so.2', 'libupdated.so.3', 'pkgconfig'], ['libnew.so.1.0.0', 'libnew.so.1', 'libnew.a', 'libold.so.2', 'libupdated.so.3', 'pkgconfig']);
        $fs->shouldReceive('isSymlink')->andReturnUsing(static function ($path) {
            return $path === '/usr/local/lib/libnew.so.1';
        });
        $fs->shouldReceive('isFile')->andReturnUsing(static function ($path) {
            return $path !== '/usr/local/lib/pkgconfig';
        });
        $fs->shouldReceive('getLastModificationTimestamp')->with('/usr/local/lib/libupdated.so.3')->andReturn(100, 200);
        $fs->shouldReceive('getLastModificationTimestamp')->andReturn(100);
        $fs->shouldReceive('getFileSize')->andReturn(1);
        $fs->shouldReceive('run')->andReturnUsing(static function (Command $command) use (&$strips) {
            if ($command->getCommand() === '/usr/bin/strip') {
                $strips[] = $command->getArguments();
            }

            return [0, ''];
        });
        $os = M::mock(OS\Debian::class);
        $os->shouldReceive('getFilesystem')->andReturn($fs);
        $php = M::mock(PHPInfo::class);
        $downloader = M::mock(Downloader::class);
        $downloader->shouldReceive('saveAs')->once();
        $archiveExtractor = M::mock(ArchiveExtractor::class);
        $archiveExtractor->shouldReceive('extractTo')->once()->andReturn('/src');
        $stateFilesystem = M::mock(Filesystem::class);
        $stateFilesystem->shouldReceive('createVolatileDirectory')->andReturn(new VolatileDirectory('/tmp/ipe', M::mock(Filesystem::class)->shouldIgnoreMissing()));
        $library = new FakeCompiledLibrary($php, $os, new Values(), $downloader, $archiveExtractor, self::createBuildTools($php, $fs, $os), (new BuildOptions())->withType($buildType), new \IPE\Logger());
        $library->install(new State($php, $stateFilesystem));
        self::assertSame($expectedStrips, $strips);
    }
}
