<?php

namespace IPE\Test\SystemDependencies;

use IPE\Exception;
use IPE\Extensions\oci8;
use IPE\Extensions\pdo_oci;
use IPE\Filesystem;
use IPE\Filesystem\Command;
use IPE\Filesystem\Downloader;
use IPE\Filesystem\VolatileDirectory;
use IPE\Installer\State;
use IPE\Option\ConfigureOption;
use IPE\Option\Values;
use IPE\OS;
use IPE\SystemDependencies\dtrace;
use IPE\SystemDependencies\oracleinstantclient;
use IPE\SystemDependencies\unzip;
use IPE\SystemPackager\Homebrew;
use IPE\SystemPackager\Package;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class OracleinstantclientTest extends TestCase
{
    /**
     * @public
     * @var string
     */
    const LIBRARY_PATH = '/usr/lib/oracle/21.1/client64/lib';

    /**
     * @var list<string>
     */
    private $commands = [];

    /**
     * @var list<string>
     */
    private $downloads = [];

    /**
     * @var array<string, string>
     */
    private $writtenFiles = [];

    /**
     * @var array<string, string>
     */
    private $symlinks = [];

    /**
     * @var list<string>
     */
    private $deletedFiles = [];

    /**
     * @param int $bits
     * @param int $majorMinorVersion
     * @param non-empty-string $rawMachineArchitecture
     *
     * @return \IPE\PHPInfo
     */
    private static function createPHP($bits = 64, $majorMinorVersion = 804, $rawMachineArchitecture = 'x86_64')
    {
        $php = self::mockPHPInfoOnMachine($rawMachineArchitecture, $bits);
        $php->shouldReceive('getMajorMinorVersion')->andReturn($majorMinorVersion);

        return $php;
    }

    /**
     * @param class-string<\IPE\OS\Posix> $class
     * @param int $version
     * @param \IPE\Filesystem|null $fs
     *
     * @return \IPE\OS\Posix&\Mockery\MockInterface
     */
    private static function createOS($class, $version = 0, $fs = null)
    {
        $os = M::mock($class);
        self::assertInstanceOf(OS\Posix::class, $os);
        $os->shouldReceive('getNumericVersion')->andReturn($version);
        $os->shouldReceive('getDisplayName')->andReturn('The OS');
        if ($fs !== null) {
            $os->shouldReceive('getFilesystem')->andReturn($fs);
        }

        return $os;
    }

    /**
     * @param list<string> $existing the paths that already exist
     * @param array<string, string> $files the content of the files that can be read
     *
     * @return \IPE\Filesystem
     */
    private function createFilesystem(array $existing = [], array $files = [])
    {
        $check = static function ($path) use ($existing) {
            return in_array($path, $existing, true);
        };
        $fs = M::mock(Filesystem::class)->shouldIgnoreMissing();
        $fs->shouldReceive('exists')->andReturnUsing($check);
        $fs->shouldReceive('isFile')->andReturnUsing($check);
        $fs->shouldReceive('isDirectory')->andReturnUsing($check);
        $fs->shouldReceive('isSymlink')->andReturn(false);
        $fs->shouldReceive('listDirectoryContents')->with('/lib')->andReturn(['/lib/apk', '/lib/ld-musl-x86_64.so.1']);
        $fs->shouldReceive('readFile')->andReturnUsing(static function ($path) use ($files) {
            return is_string($path) ? $files[$path] : '';
        });
        $fs->shouldReceive('writeFile')->andReturnUsing(function ($path, $content) {
            if (is_string($path) && is_string($content)) {
                $this->writtenFiles[$path] = $content;
            }
        });
        $fs->shouldReceive('createSymlink')->andReturnUsing(function ($target, $link) {
            if (is_string($target) && is_string($link)) {
                $this->symlinks[$link] = $target;
            }
        });
        $fs->shouldReceive('deleteFile')->andReturnUsing(function ($path) {
            if (is_string($path)) {
                $this->deletedFiles[] = $path;
            }
        });
        $fs->shouldReceive('resolveCommand')->with('brew')->andReturn('/opt/homebrew/bin/brew');
        $fs->shouldReceive('run')->andReturnUsing(function (Command $command) {
            $this->commands[] = $command->getCommand();
            if ($command->getCommand() === 'gcc') {
                return [0, "x86_64-linux-gnu\n"];
            }
            if ($command->getCommand() === '/opt/homebrew/bin/brew') {
                return [0, "/opt/homebrew\n"];
            }

            return [0, ''];
        });

        return $fs;
    }

    /**
     * @param bool $basic
     * @param \IPE\PHPInfo|null $php
     *
     * @return \IPE\SystemDependencies\oracleinstantclient
     */
    private function createDependency(OS\Posix $os, $basic = false, $php = null)
    {
        $downloader = M::mock(Downloader::class);
        $downloader->shouldReceive('saveAs')->andReturnUsing(function ($url) {
            if (is_string($url)) {
                $this->downloads[] = $url;
            }
        });
        $extractor = M::mock(Filesystem\ArchiveExtractor::class);
        $extractor->shouldReceive('extractTo')->andReturn('/extracted');

        return new oracleinstantclient($php === null ? self::createPHP() : $php, $os, new Values([], $basic ? [oracleinstantclient::OPTION_BASIC => true] : []), $downloader, $extractor, new \IPE\Logger());
    }

    /**
     * @param list<\Closure> $shutdownCallbacks receives the registered shutdown callbacks
     *
     * @return \IPE\Installer\State
     */
    private static function createState(array &$shutdownCallbacks = [])
    {
        $state = M::mock(State::class);
        $state->shouldReceive('getVolatileDir')->andReturn(new VolatileDirectory('/tmp/ipe', M::mock(Filesystem::class)->shouldIgnoreMissing()));
        $state->shouldReceive('registerShutdownCallback')->andReturnUsing(static function (\Closure $callback) use (&$shutdownCallbacks, $state) {
            $shutdownCallbacks[] = $callback;

            return $state;
        });

        return $state;
    }

    /**
     * @return void
     */
    public function testSystemPackages()
    {
        $state = self::createState();
        self::assertSame(['libaio', 'libc6-compat'], $this->createDependency(self::createOS(OS\Alpine::class))->getSystemPackages($state)->getPersistent());
        self::assertSame(['libaio', 'libc6-compat', 'libgcc'], $this->createDependency(self::createOS(OS\Alpine::class), false, self::createPHP(64, 804, 'aarch64'))->getSystemPackages($state)->getPersistent());
        self::assertSame(['libaio', 'libc6-compat', 'libnsl'], $this->createDependency(self::createOS(OS\Alpine::class), false, self::createPHP(32, 804, 'i686'))->getSystemPackages($state)->getPersistent());
        self::assertSame(['libaio1t64'], $this->createDependency(self::createOS(OS\Debian::class, OS\Debian::TRIXIE))->getSystemPackages($state)->getPersistent());
        self::assertSame(['^libaio[0-9]*$'], $this->createDependency(self::createOS(OS\Debian::class, OS\Debian::TRIXIE - 1))->getSystemPackages($state)->getPersistent());
        self::assertSame(['libaio'], $this->createDependency(self::createOS(OS\AlmaLinux::class, 9))->getSystemPackages($state)->getPersistent());
        self::assertSame([unzip::HANDLE], $this->createDependency(self::createOS(OS\Debian::class))->getRequiredDependencies());
        self::assertTrue($this->createDependency(self::createOS(OS\MacOS::class))->getSystemPackages($state)->isEmpty());
        $this->expectException(Exception\UnsupportedOS::class);
        $this->createDependency(M::mock(OS\Posix::class)->shouldIgnoreMissing())->getSystemPackages($state);
    }

    /**
     * @return void
     */
    public function testUnzipOnOldAlpine()
    {
        $state = self::createState();
        $php = self::createPHP();
        self::assertSame(['libarchive-tools'], (new unzip($php, self::createOS(OS\Alpine::class, 307), new Values()))->getSystemPackages($state)->getVolatile());
        self::assertTrue((new unzip($php, self::createOS(OS\Alpine::class, 308), new Values()))->getSystemPackages($state)->isEmpty());
    }

    /**
     * @return void
     */
    public function testLibraryPath()
    {
        self::assertSame(self::LIBRARY_PATH, oracleinstantclient::getLibraryPath(self::createPHP(), self::createOS(OS\Debian::class)));
        self::assertSame('/usr/lib/oracle/19.10/client64/lib', oracleinstantclient::getLibraryPath(self::createPHP(64, 804, 'aarch64'), self::createOS(OS\Debian::class)));
        self::assertSame('/usr/lib/oracle/19.9/client/lib', oracleinstantclient::getLibraryPath(self::createPHP(32), self::createOS(OS\Debian::class)));
    }

    /**
     * @return void
     */
    public function testUnsupportedArchitecture()
    {
        self::assertSame('/usr/lib/oracle/19.9/client/lib', oracleinstantclient::getLibraryPath(self::createPHP(32), self::createOS(OS\Debian::class)));
        $this->expectException(Exception\UnsupportedOS::class);
        $this->expectExceptionMessage('not available for riscv64');
        oracleinstantclient::getLibraryPath(self::createPHP(64, 804, 'riscv64'), self::createOS(OS\Debian::class));
    }

    /**
     * @return void
     */
    public function testInstallOnDebian()
    {
        $directory = '/usr/lib/x86_64-linux-gnu';
        $os = self::createOS(OS\Debian::class, OS\Debian::TRIXIE, $this->createFilesystem(["{$directory}/libaio.so.1t64"]));
        $dependency = $this->createDependency($os);
        $shutdownCallbacks = [];
        $dependency->install(self::createState($shutdownCallbacks));
        $base = 'https://download.oracle.com/otn_software/linux/instantclient/211000/';
        self::assertSame([
            "{$base}instantclient-basiclite-linux.x64-21.1.0.0.0.zip",
            "{$base}instantclient-sdk-linux.x64-21.1.0.0.0.zip",
        ], $this->downloads);
        self::assertSame(['gcc', 'mv', 'ldconfig'], $this->commands);
        self::assertSame([
            "{$directory}/libaio.so.1" => "{$directory}/libaio.so.1t64",
            self::LIBRARY_PATH . '/sdk' => '/extracted/sdk',
        ], $this->symlinks);
        self::assertSame(['/etc/ld.so.conf.d/oracle-instantclient.conf' => self::LIBRARY_PATH . "\n"], $this->writtenFiles);
        $this->deletedFiles = [];
        self::assertCount(1, $shutdownCallbacks);
        $shutdownCallbacks[0]();
        self::assertSame([self::LIBRARY_PATH . '/sdk'], $this->deletedFiles);
    }

    /**
     * @return \IPE\OS\MacOS&\Mockery\MockInterface
     */
    private function createMacOS()
    {
        $os = self::createOS(OS\MacOS::class, 26, $this->createFilesystem());
        $os->shouldReceive('getSystemPackager')->andReturn(new Homebrew($os));
        self::assertInstanceOf(OS\MacOS::class, $os);

        return $os;
    }

    /**
     * @return void
     */
    public function testLibraryPathOnMacOS()
    {
        self::assertSame('/opt/homebrew/oracle-instantclient/23.26', oracleinstantclient::getLibraryPath(self::createPHP(64, 804, 'arm64'), $this->createMacOS()));
        self::assertSame('/opt/homebrew/oracle-instantclient/19.16', oracleinstantclient::getLibraryPath(self::createPHP(), $this->createMacOS()));
    }

    /**
     * @return void
     */
    public function testInstallOnMacOS()
    {
        $os = $this->createMacOS();
        $dependency = $this->createDependency($os, false, self::createPHP(64, 804, 'arm64'));
        $state = self::createState();
        $dependency->install($state);
        $base = 'https://download.oracle.com/otn_software/mac/instantclient/2326300/';
        self::assertSame([
            "{$base}instantclient-basiclite-macos.arm64-23.26.3.0.0.dmg",
            "{$base}instantclient-sdk-macos.arm64-23.26.3.0.0.dmg",
        ], $this->downloads);
        self::assertSame(['/opt/homebrew/bin/brew', 'hdiutil', 'cp', 'hdiutil', 'mv', 'hdiutil', 'cp', 'hdiutil'], $this->commands);
        self::assertSame([], $this->writtenFiles);
        self::assertCount(1, $this->symlinks);
        self::assertArrayHasKey('/opt/homebrew/oracle-instantclient/23.26/sdk', $this->symlinks);
        self::assertStringEndsWith('/sdk', $this->symlinks['/opt/homebrew/oracle-instantclient/23.26/sdk']);
    }

    /**
     * @return void
     */
    public function testBasicPackage()
    {
        $os = self::createOS(OS\Debian::class, OS\Debian::TRIXIE - 1, $this->createFilesystem());
        $this->createDependency($os, true)->install(self::createState());
        self::assertStringContainsString('/instantclient-basic-linux.x64-', $this->downloads[0]);
        self::assertNotContains('gcc', $this->commands);
    }

    /**
     * @return void
     */
    public function testAlreadyInstalled()
    {
        $configuration = '/etc/ld.so.conf.d/oracle-instantclient.conf';
        $os = self::createOS(OS\Debian::class, 0, $this->createFilesystem([self::LIBRARY_PATH, self::LIBRARY_PATH . '/sdk', $configuration]));
        $shutdownCallbacks = [];
        $this->createDependency($os)->install(self::createState($shutdownCallbacks));
        self::assertSame([], $shutdownCallbacks);
        self::assertSame([], $this->downloads);
        self::assertSame([], $this->commands);
        self::assertSame([], $this->writtenFiles);
        self::assertSame([], $this->deletedFiles);
    }

    /**
     * @return void
     */
    public function testAlpineLoaderWithoutPathFile()
    {
        $os = self::createOS(OS\Alpine::class, 322, $this->createFilesystem(['/lib/libc.so.6']));
        $this->createDependency($os)->install(self::createState());
        self::assertSame(['/etc/ld-musl-x86_64.path' => '/lib64:/lib:/usr/local/lib:/usr/lib:' . self::LIBRARY_PATH . "\n"], $this->writtenFiles);
        self::assertSame('/lib/libc.so.6', $this->symlinks['/usr/lib/libresolv.so.2']);
    }

    /**
     * @return void
     */
    public function testAlpineLoaderWithPathFile()
    {
        $file = '/etc/ld-musl-x86_64.path';
        $os = self::createOS(OS\Alpine::class, 322, $this->createFilesystem([$file], [$file => "/lib:/usr/lib\n"]));
        $this->createDependency($os)->install(self::createState());
        self::assertSame([$file => '/lib:/usr/lib:' . self::LIBRARY_PATH . "\n"], $this->writtenFiles);
        $this->writtenFiles = [];
        $os = self::createOS(OS\Alpine::class, 322, $this->createFilesystem([$file], [$file => '/lib:' . self::LIBRARY_PATH . "\n"]));
        $this->createDependency($os)->install(self::createState());
        self::assertSame([], $this->writtenFiles);
    }

    /**
     * @return void
     */
    public function testPdoOciConfigurationDependsOnPHP()
    {
        $os = self::createOS(OS\Debian::class);
        $options = new Values();
        self::assertSame(['--with-pdo-oci=instantclient,' . self::LIBRARY_PATH . ',12.1'], (new pdo_oci(self::createPHP(64, 506), $os))->getConfigureArguments(self::createBuildContext('', $options)));
        self::assertSame(['--with-pdo-oci=instantclient,' . self::LIBRARY_PATH], (new pdo_oci(self::createPHP(64, 700), $os))->getConfigureArguments(self::createBuildContext('', $options)));
        self::assertSame(['--with-oci8=instantclient,' . self::LIBRARY_PATH], (new oci8(self::createPHP(64, 506), $os))->getConfigureArguments(self::createBuildContext('', $options)));
    }

    /**
     * @return void
     */
    public function testSystemPackageNames()
    {
        $php = self::createPHP();
        $phpPackage = new Package('php84-php-cli', '8.4.27-1.el9.remi', 'php84-php');
        self::assertSame([], (new oci8($php, self::createOS(OS\AlmaLinux::class, 9)))->getSystemPackageNames($phpPackage));
        self::assertSame([], (new pdo_oci($php, self::createOS(OS\Fedora::class, 44)))->getSystemPackageNames($phpPackage));
        self::assertNull((new oci8($php, self::createOS(OS\Debian::class)))->getSystemPackageNames($phpPackage));
    }

    /**
     * @return void
     */
    public function testDTraceOnRHELLike()
    {
        $php = self::createPHP(64, 802);
        $options = new Values();
        $oci8 = new oci8($php, self::createOS(OS\AlmaLinux::class, 9));
        self::assertSame([oracleinstantclient::HANDLE, dtrace::HANDLE], $oci8->getRequiredSystemDependencies('', $options));
        self::assertSame(['--with-oci8=instantclient,' . self::LIBRARY_PATH, 'PHP_DTRACE=yes'], $oci8->getConfigureArguments(self::createBuildContext('', $options)));
        $oci8 = new oci8($php, self::createOS(OS\Debian::class));
        self::assertSame([oracleinstantclient::HANDLE], $oci8->getRequiredSystemDependencies('', $options));
        self::assertSame(['--with-oci8=instantclient,' . self::LIBRARY_PATH], $oci8->getConfigureArguments(self::createBuildContext('', $options)));
        self::assertSame([oracleinstantclient::HANDLE], (new pdo_oci($php, self::createOS(OS\AlmaLinux::class, 9)))->getRequiredSystemDependencies('', $options));
    }

    /**
     * @return void
     */
    public function testDTracePackages()
    {
        self::assertSame(['systemtap-sdt-dev'], self::getDTracePackages(self::createOS(OS\Debian::class, OS\Debian::TRIXIE)));
        self::assertSame(['systemtap-sdt-devel'], self::getDTracePackages(self::createOS(OS\AlmaLinux::class, 8)));
        self::assertSame(['systemtap-sdt-devel', 'systemtap-sdt-dtrace'], self::getDTracePackages(self::createOS(OS\AlmaLinux::class, 9)));
        self::assertSame(['systemtap-sdt-devel', 'systemtap-sdt-dtrace'], self::getDTracePackages(self::createOS(OS\Fedora::class, 44)));
        $this->expectException(Exception\UnsupportedOS::class);
        self::getDTracePackages(self::createOS(OS\Alpine::class, 322));
    }

    /**
     * @return string[]
     */
    private static function getDTracePackages(OS\Posix $os)
    {
        return (new dtrace(self::createPHP(), $os, new Values()))->getSystemPackages(self::createState())->getVolatile();
    }

    /**
     * @return void
     */
    public function testExtensionConfiguration()
    {
        $php = self::createPHP();
        $os = self::createOS(OS\Debian::class);
        $options = new Values();
        self::assertSame(['--with-oci8=instantclient,' . self::LIBRARY_PATH], (new oci8($php, $os))->getConfigureArguments(self::createBuildContext('', $options)));
        self::assertSame(['--with-pdo-oci=instantclient,' . self::LIBRARY_PATH], (new pdo_oci($php, $os))->getConfigureArguments(self::createBuildContext('', $options)));
        foreach ([[oci8::getOptions(), 'with-oci8'], [pdo_oci::getOptions(), 'with-pdo-oci']] as list($declared, $name)) {
            self::assertCount(1, $declared);
            self::assertInstanceOf(ConfigureOption::class, $declared[0]);
            self::assertSame($name, $declared[0]->getName());
            // A default would be passed to configure after the path of the client
            self::assertFalse($declared[0]->hasDefault());
        }
        $this->expectException(Exception\UnsupportedOS::class);
        (new oci8($php, M::mock(OS\Windows::class)->shouldIgnoreMissing()))->getConfigureArguments(self::createBuildContext('', $options));
    }
}
