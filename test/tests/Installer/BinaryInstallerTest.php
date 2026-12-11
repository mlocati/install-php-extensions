<?php

namespace IPE\Test\Installer;

use IPE\Exception;
use IPE\Extension;
use IPE\Extension\Resolved;
use IPE\Filesystem;
use IPE\Filesystem\Command;
use IPE\Installer\BinaryInstaller;
use IPE\Installer\BuildOptions;
use IPE\Installer\CompiledExtension;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\Test\Support\ResolverTest\FakeBinaryExtension;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class BinaryInstallerTest extends TestCase
{
    /**
     * @param string $buildType
     * @param \IPE\OS|null $os NULL for a Linux-like OS
     *
     * @return \IPE\Installer\BinaryInstaller
     */
    private static function createInstaller(Filesystem $fs, $buildType = BuildOptions::TYPE_OPTIMIZED, $os = null)
    {
        $php = M::mock(PHPInfo::class);
        $php->shouldReceive('getExtensionDir')->andReturn('/ext');

        return new BinaryInstaller($php, $fs, self::createBuildTools($php, $fs, $os), (new BuildOptions())->withType($buildType), new \IPE\Logger());
    }

    /**
     * @return \IPE\Extension\Resolved
     */
    private static function createResolved(Filesystem $fs)
    {
        $os = M::mock(OS::class);
        $os->shouldReceive('getFilesystem')->andReturn($fs);

        return new Resolved(new FakeBinaryExtension(M::mock(PHPInfo::class), $os, M::mock(Filesystem\Downloader::class), 'module-file.so'), '/src', '', Resolved::ORIGIN_BINARY);
    }

    /**
     * @param string $strip the path of the strip command
     * @param bool $extensionDirExists
     *
     * @return \IPE\Filesystem&\Mockery\MockInterface
     */
    private static function createFilesystem($strip = '', $extensionDirExists = true)
    {
        $fs = M::mock(Filesystem::class);
        $fs->shouldReceive('getDirectorySeparator')->andReturn('/');
        $fs->shouldReceive('isFile')->andReturn(true);
        $fs->shouldReceive('isDirectory')->with('/ext')->andReturn($extensionDirExists);
        $fs->shouldReceive('resolveCommand')->with('strip')->andReturn($strip);

        return $fs;
    }

    /**
     * @param \IPE\Filesystem&\Mockery\MockInterface $fs
     * @param non-empty-string $modulePath
     * @param non-empty-string $flag
     *
     * @return void
     */
    private static function expectStrip($fs, $modulePath, $flag = '--strip-all')
    {
        $fs->shouldReceive('getFileSize')->with($modulePath)->andReturn(300000, 100000);
        $fs->shouldReceive('run')->once()->with(self::isCommand(Command::create('/usr/bin/strip', [$flag, $modulePath])->withWorkingDirectory('/src')->withOutput(Command::OUTPUT_SHOW)))->andReturn([0, '']);
    }

    /**
     * @return void
     */
    public function testInstall()
    {
        $fs = self::createFilesystem();
        $fs->shouldReceive('copyFile')->once()->with('/src/module-file.so', '/ext/fakebinary.so');
        $resolved = self::createResolved($fs);
        $installed = self::createInstaller($fs)->install($resolved);
        self::assertInstanceOf(CompiledExtension::class, $installed);
        self::assertSame('fakebinary', $installed->getModuleName());
        self::assertSame('/ext/fakebinary.so', $installed->getModulePath());
        self::assertFalse($installed->isZendExtension());
        self::assertSame("fakebinary.setting=1\n", $installed->getIniSettings());
        self::assertSame($resolved, $installed->getResolved());
    }

    /**
     * @return void
     */
    public function testInstallCreatesExtensionDirectory()
    {
        $fs = self::createFilesystem('', false);
        $fs->shouldReceive('createDirectory')->once()->with('/ext', 0755)->ordered();
        $fs->shouldReceive('copyFile')->once()->with('/src/module-file.so', '/ext/fakebinary.so')->ordered();
        self::createInstaller($fs)->install(self::createResolved($fs));
    }

    /**
     * @return void
     */
    public function testStrip()
    {
        $fs = self::createFilesystem('/usr/bin/strip');
        $fs->shouldReceive('copyFile')->once()->with('/src/module-file.so', '/ext/fakebinary.so');
        self::expectStrip($fs, '/ext/fakebinary.so');
        $resolved = self::createResolved($fs);
        self::assertInstanceOf(CompiledExtension::class, self::createInstaller($fs)->install($resolved));
    }

    /**
     * @return void
     */
    public function testStripOnMacOS()
    {
        $fs = self::createFilesystem('/usr/bin/strip');
        $fs->shouldReceive('copyFile')->once()->with('/src/module-file.so', '/ext/fakebinary.so');
        self::expectStrip($fs, '/ext/fakebinary.so', '-x');
        $resolved = self::createResolved($fs);
        self::assertInstanceOf(CompiledExtension::class, self::createInstaller($fs, BuildOptions::TYPE_OPTIMIZED, M::mock(OS\MacOS::class))->install($resolved));
    }

    /**
     * @return void
     */
    public function testKeepSymbols()
    {
        $fs = self::createFilesystem('/usr/bin/strip');
        $fs->shouldReceive('copyFile')->once()->with('/src/module-file.so', '/ext/fakebinary.so');
        $fs->shouldNotReceive('run');
        $resolved = self::createResolved($fs);
        self::assertInstanceOf(CompiledExtension::class, self::createInstaller($fs, BuildOptions::TYPE_WITH_SYMBOLS)->install($resolved));
    }

    /**
     * @return void
     */
    public function testVendorInstaller()
    {
        $fs = self::createFilesystem('/usr/bin/strip');
        self::expectStrip($fs, '/ext/vendor.so');
        $values = new Values();
        $extension = M::mock(Extension::class . ', ' . Extension\ProvidesBinaryInstaller::class);
        $extension->shouldReceive('getHandle')->andReturn('vendor');
        $extension->shouldReceive('runBinaryInstaller')->once()->with(M::on(static function (Extension\BuildContext $context) use ($values) {
            return $context->getSourceDirectory() === '/src' && $context->getVersion() === '1.2.3' && $context->getOptionValues() === $values;
        }));
        $resolved = new Resolved($extension, '/src', '1.2.3', Resolved::ORIGIN_BINARY, null, $values);
        self::assertNull(self::createInstaller($fs)->install($resolved));
    }

    /**
     * @return void
     */
    public function testNotBinary()
    {
        $this->expectException(Exception\InvalidArgument::class);
        self::createInstaller(self::createFilesystem())->install(new Resolved(null, '/src', '', Resolved::ORIGIN_URL));
    }
}
