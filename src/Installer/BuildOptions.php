<?php

namespace IPE\Installer;

use IPE\Exception;

/**
 * How PHP extensions and system dependencies should be compiled.
 *
 * Instances are immutable: the with... methods return a modified copy.
 */
final class BuildOptions
{
    /**
     * Build type: optimized, with the debug symbols stripped from the module.
     *
     * @public
     * @var string
     */
    const TYPE_OPTIMIZED = 'optimized';

    /**
     * Build type: optimized, keeping the debug symbols in the module.
     *
     * @public
     * @var string
     */
    const TYPE_WITH_SYMBOLS = 'with-symbols';

    /**
     * Build type: no optimizations, with the debug symbols.
     *
     * @public
     * @var string
     */
    const TYPE_DEBUG = 'debug';

    /**
     * Stack protector: -fstack-protector-strong if the compiler supports it, -fstack-protector otherwise.
     *
     * @public
     * @var string
     */
    const STACK_PROTECTOR_AUTO = 'auto';

    /**
     * Stack protector: -fstack-protector-strong.
     *
     * @public
     * @var string
     */
    const STACK_PROTECTOR_STRONG = 'strong';

    /**
     * Stack protector: -fstack-protector.
     *
     * @public
     * @var string
     */
    const STACK_PROTECTOR_BASIC = 'basic';

    /**
     * Stack protector: disabled (-fno-stack-protector).
     *
     * @public
     * @var string
     */
    const STACK_PROTECTOR_NONE = 'none';

    /**
     * @var non-negative-int
     */
    private $parallelJobs = 0;

    /**
     * @var string
     */
    private $type = self::TYPE_OPTIMIZED;

    /**
     * @var string
     */
    private $stackProtector = self::STACK_PROTECTOR_AUTO;

    /**
     * @var bool
     */
    private $fetchGitSubmodules = false;

    /**
     * @return non-empty-list<non-empty-string>
     */
    public static function getTypes()
    {
        return [
            self::TYPE_OPTIMIZED,
            self::TYPE_WITH_SYMBOLS,
            self::TYPE_DEBUG,
        ];
    }

    /**
     * @return non-empty-list<non-empty-string>
     */
    public static function getStackProtectors()
    {
        return [
            self::STACK_PROTECTOR_AUTO,
            self::STACK_PROTECTOR_STRONG,
            self::STACK_PROTECTOR_BASIC,
            self::STACK_PROTECTOR_NONE,
        ];
    }

    /**
     * @return non-negative-int 0 for one job per available processor
     */
    public function getParallelJobs()
    {
        return $this->parallelJobs;
    }

    /**
     * @param int $value 0 for one job per available processor
     *
     * @throws \IPE\Exception\InvalidArgument
     *
     * @return self
     */
    public function withParallelJobs($value)
    {
        if ($value < 0) {
            throw new Exception\InvalidArgument('Invalid argument $value');
        }
        $result = clone $this;
        $result->parallelJobs = $value;

        return $result;
    }

    /**
     * @return string one of the TYPE_... constants
     */
    public function getType()
    {
        return $this->type;
    }

    /**
     * @param string $value one of the TYPE_... constants
     *
     * @throws \IPE\Exception\InvalidArgument
     *
     * @return self
     */
    public function withType($value)
    {
        if (!in_array($value, self::getTypes(), true)) {
            throw new Exception\InvalidArgument('Invalid argument $value');
        }
        $result = clone $this;
        $result->type = $value;

        return $result;
    }

    /**
     * @return string one of the STACK_PROTECTOR_... constants
     */
    public function getStackProtector()
    {
        return $this->stackProtector;
    }

    /**
     * @param string $value one of the STACK_PROTECTOR_... constants
     *
     * @throws \IPE\Exception\InvalidArgument
     *
     * @return self
     */
    public function withStackProtector($value)
    {
        if (!in_array($value, self::getStackProtectors(), true)) {
            throw new Exception\InvalidArgument('Invalid argument $value');
        }
        $result = clone $this;
        $result->stackProtector = $value;

        return $result;
    }

    /**
     * The CFLAGS and CXXFLAGS to be used to compile the extensions and the libraries.
     * Passed to configure, they replace its default (-g -O2).
     *
     * @param \IPE\Installer\BuildTools $buildTools used to check what the compiler supports
     *
     * @throws \IPE\Exception\IO
     *
     * @return \IPE\Installer\CompilerFlags
     */
    public function getCompilerFlags(BuildTools $buildTools)
    {
        $flags = new CompilerFlags\Value([
            // clang warns about the GCC-only flags, and that breaks the configure checks that use -Werror
            '-Wno-unknown-warning-option',
            // Warnings that only add noise to the logs
            '-Wno-unused-variable',
            '-Wno-unused-but-set-variable',
            $this->type === self::TYPE_DEBUG ? '-O0' : '-O2',
            $this->getDebugInfoFlag(),
            $this->getStackProtectorFlag($buildTools),
        ]);

        return new CompilerFlags([
            // Warnings that only add noise to the logs (GCC 14 turns some of them into errors)
            'CFLAGS' => $flags->withAppended([
                '-Wno-incompatible-pointer-types',
                '-Wno-int-conversion',
                '-Wno-implicit-int',
                '-Wno-return-mismatch',
                '-Wno-declaration-missing-parameter-type',
                '-Wno-discarded-qualifiers',
            ]),
            'CXXFLAGS' => $flags,
        ]);
    }

    /**
     * The EXTRA_CFLAGS and EXTRA_CXXFLAGS to be passed to make when compiling the extensions.
     * PHP uses them only to compile the sources of the extension (not in the configure checks), after the flags that config.m4 may set (for example, grpc adds -g -O2).
     * With GCC < 14 calling an undeclared function (for example, one removed in newer PHP versions) is just a warning: the module builds, but it fails at runtime.
     *
     * @return \IPE\Installer\CompilerFlags
     */
    public function getExtraCompilerFlags()
    {
        // The optimization level chosen by config.m4 is kept, unless we want a debug build
        $flags = new CompilerFlags\Value($this->type === self::TYPE_DEBUG ? ['-O0', $this->getDebugInfoFlag()] : [$this->getDebugInfoFlag()]);

        return new CompilerFlags([
            'EXTRA_CFLAGS' => $flags->withAppended(['-Werror=implicit-function-declaration']),
            'EXTRA_CXXFLAGS' => $flags,
        ]);
    }

    /**
     * @return non-empty-string
     */
    public function getCMakeBuildType()
    {
        switch ($this->type) {
            case self::TYPE_DEBUG:
                return 'Debug';
            case self::TYPE_WITH_SYMBOLS:
                return 'RelWithDebInfo';
            default:
                return 'Release';
        }
    }

    /**
     * The optimized builds are stripped: generating the debug information would only slow down the compilation (the generated code is the same).
     *
     * @return non-empty-string
     */
    private function getDebugInfoFlag()
    {
        return $this->type === self::TYPE_OPTIMIZED ? '-g0' : '-g';
    }

    /**
     * Debian's gcc doesn't enable the stack protector by default.
     *
     * @throws \IPE\Exception\IO
     *
     * @return non-empty-string
     */
    private function getStackProtectorFlag(BuildTools $buildTools)
    {
        switch ($this->stackProtector) {
            case self::STACK_PROTECTOR_STRONG:
                return '-fstack-protector-strong';
            case self::STACK_PROTECTOR_BASIC:
                return '-fstack-protector';
            case self::STACK_PROTECTOR_NONE:
                return '-fno-stack-protector';
            default:
                // -fstack-protector-strong requires GCC 4.9 (Ubuntu 14.04 has GCC 4.8)
                return $buildTools->isCompilerFlagSupported('-fstack-protector-strong') ? '-fstack-protector-strong' : '-fstack-protector';
        }
    }

    /**
     * Should we fetch the git submodules that are missing from the source code of the extensions?
     *
     * @return bool
     */
    public function isFetchGitSubmodules()
    {
        return $this->fetchGitSubmodules;
    }

    /**
     * @param bool $value
     *
     * @return self
     */
    public function withFetchGitSubmodules($value)
    {
        $result = clone $this;
        $result->fetchGitSubmodules = $value;

        return $result;
    }
}
