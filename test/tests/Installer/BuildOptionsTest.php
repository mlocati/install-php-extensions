<?php

namespace IPE\Test\Installer;

use IPE\Exception;
use IPE\Filesystem;
use IPE\Filesystem\Command;
use IPE\Filesystem\VolatileDirectory;
use IPE\Installer\BuildOptions;
use IPE\PHPInfo;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class BuildOptionsTest extends TestCase
{
    /**
     * @return void
     */
    public function testDefaults()
    {
        $options = new BuildOptions();
        self::assertSame(0, $options->getParallelJobs());
        self::assertSame(BuildOptions::TYPE_OPTIMIZED, $options->getType());
        self::assertSame(BuildOptions::STACK_PROTECTOR_AUTO, $options->getStackProtector());
    }

    /**
     * @return void
     */
    public function testInstancesAreImmutable()
    {
        $original = new BuildOptions();
        $modified = $original->withParallelJobs(3)->withType(BuildOptions::TYPE_DEBUG);
        self::assertSame(3, $modified->getParallelJobs());
        self::assertSame(BuildOptions::TYPE_DEBUG, $modified->getType());
        self::assertSame(0, $original->getParallelJobs());
        self::assertSame(BuildOptions::TYPE_OPTIMIZED, $original->getType());
    }

    /**
     * @return void
     */
    public function testInvalidValues()
    {
        $options = new BuildOptions();
        try {
            $options->withParallelJobs(-1);
            self::fail('Expected exception not thrown');
        } catch (Exception\InvalidArgument $x) {
            self::assertNotSame('', $x->getMessage());
        }
        try {
            $options->withType('nope');
            self::fail('Expected exception not thrown');
        } catch (Exception\InvalidArgument $x) {
            self::assertNotSame('', $x->getMessage());
        }
        try {
            $options->withStackProtector('nope');
            self::fail('Expected exception not thrown');
        } catch (Exception\InvalidArgument $x) {
            self::assertNotSame('', $x->getMessage());
        }
    }

    /**
     * @return list<array{string, string, string, string}> the build type, and the expected flags before the stack protector, EXTRA_CXXFLAGS and CMake build type
     */
    public static function provideBuildTypes()
    {
        return [
            [BuildOptions::TYPE_OPTIMIZED, '-O2 -g0', '-g0', 'Release'],
            [BuildOptions::TYPE_WITH_SYMBOLS, '-O2 -g', '-g', 'RelWithDebInfo'],
            [BuildOptions::TYPE_DEBUG, '-O0 -g', '-O0 -g', 'Debug'],
        ];
    }

    /**
     * @dataProvider provideBuildTypes
     *
     * @param string $buildType
     * @param string $expectedFlags
     * @param string $expectedExtraFlags
     * @param string $expectedCMakeBuildType
     *
     * @return void
     */
    public function testBuildTypeFlags($buildType, $expectedFlags, $expectedExtraFlags, $expectedCMakeBuildType)
    {
        $options = (new BuildOptions())->withType($buildType)->withStackProtector(BuildOptions::STACK_PROTECTOR_STRONG);
        $buildTools = self::createBuildTools(M::mock(PHPInfo::class), M::mock(Filesystem::class));
        self::assertSame(
            [
                'CFLAGS' => "{$expectedFlags} -fstack-protector-strong " . BuildOptions::WARNING_FLAGS . ' ' . BuildOptions::C_WARNING_FLAGS,
                'CXXFLAGS' => "{$expectedFlags} -fstack-protector-strong " . BuildOptions::WARNING_FLAGS,
            ],
            $options->getCompilerFlags($buildTools)
        );
        self::assertSame(['EXTRA_CFLAGS' => "-Werror=implicit-function-declaration {$expectedExtraFlags}", 'EXTRA_CXXFLAGS' => $expectedExtraFlags], $options->getExtraCompilerFlags());
        self::assertSame($expectedCMakeBuildType, $options->getCMakeBuildType());
    }

    /**
     * @return list<array{string, int|null, string}> the stack protector option, the exit code of the compiler (NULL if not run), and the expected flag
     */
    public static function provideStackProtectors()
    {
        return [
            [BuildOptions::STACK_PROTECTOR_AUTO, 0, '-fstack-protector-strong'],
            [BuildOptions::STACK_PROTECTOR_AUTO, 1, '-fstack-protector'],
            [BuildOptions::STACK_PROTECTOR_STRONG, null, '-fstack-protector-strong'],
            [BuildOptions::STACK_PROTECTOR_BASIC, null, '-fstack-protector'],
            [BuildOptions::STACK_PROTECTOR_NONE, null, '-fno-stack-protector'],
        ];
    }

    /**
     * @dataProvider provideStackProtectors
     *
     * @param string $stackProtector
     * @param int|null $rc
     * @param string $expected
     *
     * @return void
     */
    public function testStackProtector($stackProtector, $rc, $expected)
    {
        $fs = M::mock(Filesystem::class);
        if ($rc === null) {
            $fs->shouldNotReceive('run');
        } else {
            $fs->shouldReceive('resolveCommand')->with('cc')->andReturn('/usr/bin/cc');
            $fs->shouldReceive('createVolatileDirectory')->once()->andReturn(new VolatileDirectory('/tmp/x', $fs));
            $fs->shouldReceive('writeFile')->once();
            $fs->shouldReceive('deleteDirectory')->with('/tmp/x');
            $fs->shouldReceive('run')->once()->with(self::isCommand(Command::create('cc', ['-fstack-protector-strong', '-c', '/tmp/x/test.c', '-o', '/tmp/x/test.o'])->withOutput(Command::OUTPUT_DISCARD)))->andReturn([$rc, '']);
        }
        $options = (new BuildOptions())->withStackProtector($stackProtector);
        self::assertSame($stackProtector, $options->getStackProtector());
        $flags = $options->getCompilerFlags(self::createBuildTools(M::mock(PHPInfo::class), $fs));
        self::assertSame('-O2 -g0 ' . $expected . ' ' . BuildOptions::WARNING_FLAGS, $flags['CXXFLAGS']);
    }
}
