<?php

namespace IPE;

class PHPInfo
{
    /**
     * @var \IPE\OS
     */
    private $os;

    /**
     * @var non-empty-string
     *
     * @example '/usr/bin/php'
     * @example 'C:/Path/To/php/php.exe'
     */
    private $phpBin;

    /**
     * @var non-empty-string
     *
     * @example '8.4.14'
     */
    private $version;

    /**
     * @var non-empty-string
     *
     * @example '8.1.2' for '8.1.2-1ubuntu2.14'
     */
    private $baseVersion;

    /**
     * @var int
     *
     * @example 8 for '8.4.14'
     */
    private $majorVersion;

    /**
     * @var int
     *
     * @example 804 for '8.4.14'
     */
    private $majorMinorVersion;

    /**
     * @var int
     *
     * @example 20240924
     */
    private $apiVersion;

    /**
     * @var int
     */
    private $bits;

    /**
     * @var bool
     */
    private $threadSafe;

    /**
     * The architecture reported by PHP (Unix builds report it only if configured with PHP_BUILD_ARCH).
     *
     * @var string
     *
     * @example 'x64'
     */
    private $buildArchitecture;

    /**
     * @var \IPE\Architecture|null
     */
    private $architecture;

    /**
     * @var string
     */
    private $compilerID;

    /**
     * @var non-empty-string
     */
    private $extensionDir;

    /**
     * @var string
     */
    private $iniScanDir;

    /**
     * @var list<non-empty-string>
     */
    private $iniScanDirs;

    /**
     * @var string
     */
    private $loadedIniFile;

    /**
     * @var string
     */
    private $configureCommand;

    /**
     * @var \IPE\PHPInfo\SSLLibrary|null
     */
    private $sslLibrary;

    /**
     * @var string[]
     */
    private $installedExtensions = [];

    final protected function __construct()
    {
    }

    /**
     * Describe the PHP that's running this code.
     *
     * @param \IPE\OS $os the local operating system
     *
     * @throws \IPE\Exception\InvalidArgument if the filesystem of $os is not local
     * @throws \IPE\Exception\IO
     *
     * @return static
     */
    public static function fromCurrentPHP(OS $os)
    {
        $fs = $os->getFilesystem();
        if (!$fs->isLocal()) {
            throw new Exception\InvalidArgument('The running PHP can only be described with a local filesystem');
        }
        $result = new static();
        $result->os = $os;
        $result->phpBin = $fs->getRealPath(PHP_BINARY);
        $result->setVersion(PHP_VERSION);
        $result->bits = 8 * PHP_INT_SIZE;
        $result->threadSafe = ZEND_THREAD_SAFE;
        $extensionDir = ini_get('extension_dir');
        if ($extensionDir === false || $extensionDir === '') {
            throw new Exception\IO('Unable to determine the PHP extension directory');
        }
        $result->extensionDir = self::normalizeDirectory($extensionDir, $fs);
        ob_start();
        phpinfo(INFO_GENERAL);
        $info = ob_get_clean();
        if ($info === false) {
            throw new Exception\IO('Failed to collect the general PHP info');
        }
        $result->parseGeneralInfo($info, PHP_CONFIG_FILE_SCAN_DIR, $fs);
        $result->sslLibrary = defined('OPENSSL_VERSION_TEXT') ? PHPInfo\SSLLibrary::fromVersionText(OPENSSL_VERSION_TEXT) : null;
        $installedExtensions = [];
        foreach ([false, true] as $zendExtensionFlag) {
            $installedExtensions = array_merge($installedExtensions, get_loaded_extensions($zendExtensionFlag));
        }
        $result->setInstalledExtensions($installedExtensions);

        return $result;
    }

    /**
     * @param non-empty-string $phpBin the name of the php command (looked for in the PATH), or the path of the PHP binary
     *
     * @throws \IPE\Exception\InvalidArgument if $phpBin can't be found
     * @throws \IPE\Exception\IO
     *
     * @return static
     *
     * @example fromPHPBin('php8.4', $os)
     * @example fromPHPBin('/usr/local/bin/php', $os)
     */
    public static function fromPHPBin($phpBin, OS $os)
    {
        $fs = $os->getFilesystem();
        $result = new static();
        $result->os = $os;
        if (strpbrk($phpBin, '/\\') === false) {
            $path = $fs->resolveCommand($phpBin);
            if ($path === '') {
                throw new Exception\InvalidArgument("Unable to find the PHP command '{$phpBin}'");
            }
        } else {
            if (!$fs->isFile($phpBin)) {
                throw new Exception\InvalidArgument("The PHP binary '{$phpBin}' does not exist");
            }
            $path = $phpBin;
        }
        $result->phpBin = $fs->getRealPath($path);
        $safeArguments = self::getSafeRunArguments($fs);
        list($rc, $output) = $fs->run(Filesystem\Command::create(
            $result->phpBin,
            array_merge($safeArguments, [
                '-r', 'echo ' . implode(',PHP_EOL,', [
                    'PHP_VERSION',
                    'PHP_INT_SIZE',
                    'ZEND_THREAD_SAFE ? 1 : 0',
                    "ini_get('extension_dir')",
                    'PHP_CONFIG_FILE_SCAN_DIR',
                    'implode(PHP_EOL, get_loaded_extensions(false))',
                    'implode(PHP_EOL, get_loaded_extensions(true))',
                ]) . ';',
            ])
        )->withOutput(Filesystem\Command::OUTPUT_CAPTURE_STDOUT));
        if ($rc !== 0) {
            throw new Exception\IO('Failed to inspect the specified php.');
        }
        // Empty lines are kept: PHP_CONFIG_FILE_SCAN_DIR may be empty
        $lines = Service\Regex::split('/\r?\n/', $output);
        $unexpectedOutput = static function () use ($output) {
            return new Exception\IO("Failed to inspect the specified php: unexpected output\n{$output}");
        };
        $shift = static function () use ($unexpectedOutput, &$lines) {
            $line = array_shift($lines);
            if ($line === null) {
                throw $unexpectedOutput();
            }

            return $line;
        };
        $version = $shift();
        if ($version === '') {
            throw $unexpectedOutput();
        }
        $result->setVersion($version);
        $result->bits = 8 * (int) $shift();
        $result->threadSafe = (bool) $shift();
        $extensionDir = $shift();
        if ($extensionDir === '') {
            throw $unexpectedOutput();
        }
        $result->extensionDir = self::normalizeDirectory($extensionDir, $fs);
        $defaultIniScanDir = $shift();
        $result->setInstalledExtensions($lines);
        list($rc, $info) = $fs->run(Filesystem\Command::create($result->phpBin, array_merge($safeArguments, ['-i']))->withOutput(Filesystem\Command::OUTPUT_CAPTURE_STDOUT));
        if ($rc !== 0) {
            throw new Exception\IO('Failed to collect the general info of the specified php.');
        }
        $result->parseGeneralInfo($info, $defaultIniScanDir, $fs);
        $result->detectSSLLibrary();

        return $result;
    }

    /**
     * @return non-empty-string
     *
     * @example '/usr/bin/php'
     * @example 'C:/Path/To/php/php.exe'
     */
    public function getPHPBin()
    {
        return $this->phpBin;
    }

    /**
     * Get the directory where the extensions are installed.
     *
     * @return non-empty-string
     */
    public function getExtensionDir()
    {
        return $this->extensionDir;
    }

    /**
     * Get the directory where the additional ini files should be written (it's one of the directories returned by getIniScanDirs()).
     *
     * @return string empty string if PHP doesn't scan any directory
     */
    public function getIniScanDir()
    {
        return $this->iniScanDir;
    }

    /**
     * Get all the directories scanned by PHP for additional ini files (including the ones that don't exist).
     *
     * @return list<non-empty-string>
     */
    public function getIniScanDirs()
    {
        return $this->iniScanDirs;
    }

    /**
     * @return string empty string if no php.ini is loaded
     */
    public function getLoadedIniFile()
    {
        return $this->loadedIniFile;
    }

    /**
     * Get the command used to configure PHP when it was compiled.
     *
     * @return string
     *
     * @example "'./configure' '--with-libdir=lib64' '--enable-fpm'"
     */
    public function getConfigureCommand()
    {
        return $this->configureCommand;
    }

    /**
     * Get the SSL library PHP has been built with.
     *
     * @return \IPE\PHPInfo\SSLLibrary|null NULL if the openssl extension is not loaded, or if its library is not recognized
     */
    public function getSSLLibrary()
    {
        return $this->sslLibrary;
    }

    /**
     * Detect the SSL library by running PHP (for example, because the openssl extension has been enabled).
     *
     * @throws \IPE\Exception\IO
     *
     * @return $this
     */
    public function detectSSLLibrary()
    {
        $fs = $this->os->getFilesystem();
        list($rc, $output) = $fs->run(Filesystem\Command::create(
            $this->phpBin,
            array_merge(self::getSafeRunArguments($fs), ['-r', "echo defined('OPENSSL_VERSION_TEXT') ? OPENSSL_VERSION_TEXT : '';"])
        )->withOutput(Filesystem\Command::OUTPUT_CAPTURE_STDOUT));
        if ($rc !== 0) {
            throw new Exception\IO('Failed to detect the SSL library of PHP.');
        }
        $this->sslLibrary = PHPInfo\SSLLibrary::fromVersionText($output);

        return $this;
    }

    /**
     * @return non-empty-string
     *
     * @example '8.4.14'
     */
    public function getVersion()
    {
        return $this->version;
    }

    /**
     * Get the version without the suffixes of the distributions and of the pre-releases, so that it can be compared with the requirements of the packages.
     *
     * @return non-empty-string
     *
     * @example '8.1.2' for '8.1.2-1ubuntu2.14'
     * @example '8.5.0' for '8.5.0RC1'
     */
    public function getBaseVersion()
    {
        return $this->baseVersion;
    }

    /**
     * @return int
     *
     * @example 8 for '8.4.14'
     */
    public function getMajorVersion()
    {
        return $this->majorVersion;
    }

    /**
     * @return int
     *
     * @example 804 for '8.4.14'
     */
    public function getMajorMinorVersion()
    {
        return $this->majorMinorVersion;
    }

    /**
     * Get the PHP API version (the one that phpize and php-config must match).
     *
     * @return int
     *
     * @example 20240924
     */
    public function getAPIVersion()
    {
        return $this->apiVersion;
    }

    /**
     * @return int
     *
     * @example 32
     * @example 64
     */
    public function getBits()
    {
        return $this->bits;
    }

    /**
     * @return bool
     */
    public function isThreadSafe()
    {
        return $this->threadSafe;
    }

    /**
     * Get the architecture that the binaries loaded by PHP must have.
     * It may differ from the architecture of the machine: a 32-bit PHP can run on a 64-bit machine, and Windows on ARM64 can run x64 builds of PHP.
     *
     * @throws \IPE\Exception\IO
     *
     * @return \IPE\Architecture
     */
    public function getArchitecture()
    {
        if ($this->architecture === null) {
            $this->architecture = $this->detectArchitecture();
        }

        return $this->architecture;
    }

    /**
     * @throws \IPE\Exception\IO
     *
     * @return \IPE\Architecture
     */
    private function detectArchitecture()
    {
        if ($this->buildArchitecture !== '') {
            $architecture = new Architecture($this->buildArchitecture);
            if ($architecture->getName() !== '') {
                return $architecture;
            }
        }
        $machine = $this->os->getArchitecture();
        if ($this->bits === 32) {
            // The raw name of the machine is the 64-bit one
            switch ($machine->getName()) {
                case Architecture::X64:
                    return new Architecture('i386');
                case Architecture::ARM64:
                    return new Architecture('armv7l');
            }
        }

        return $machine;
    }

    /**
     * Describe the architecture of PHP to the user.
     *
     * @throws \IPE\Exception\IO
     *
     * @return non-empty-string
     *
     * @example 'x86_64'
     * @example '32-bit PHP on x86_64'
     * @example 'x64 PHP on ARM64'
     */
    public function describeArchitecture()
    {
        $machine = $this->os->getArchitecture();
        if ($this->bits === 32) {
            return "32-bit PHP on {$machine->getRawName()}";
        }
        $architecture = $this->getArchitecture();
        if ($architecture->getName() !== $machine->getName()) {
            return "{$architecture->getRawName()} PHP on {$machine->getRawName()}";
        }

        return $machine->getRawName();
    }

    /**
     * Get the ID of the compiler PHP has been built with: the extensions must be built with a compiler with the same ID.
     *
     * @return string empty string if PHP hasn't been built with Visual C++ (for example, on Unix)
     *
     * @example 'VC15' (Visual C++ 2017)
     * @example 'VS17' (Visual C++ 2022)
     */
    public function getCompilerID()
    {
        return $this->compilerID;
    }

    /**
     * @return string[]
     */
    public function getInstalledExtensions()
    {
        return $this->installedExtensions;
    }

    /**
     * @return bool
     */
    public function isExtensionInstalled(Extension $extension)
    {
        $installedNames = array_map('strtolower', $this->installedExtensions);
        $extensionNames = array_map('strtolower', $extension::getInstalledNames());

        return array_intersect($installedNames, $extensionNames) !== [];
    }

    /**
     * Get the version of an installed extension, as reported by PHP.
     *
     * @throws \IPE\Exception\IO
     *
     * @return string empty string if the extension is not loaded, or if it doesn't report its version
     */
    public function getInstalledExtensionVersion(Extension $extension)
    {
        $fs = $this->os->getFilesystem();
        $names = implode(', ', array_map(static function ($name) { return var_export($name, true); }, $extension::getInstalledNames()));
        // Ask a new PHP process: the module may have been replaced since this one started.
        // No exclamation marks in the code: on Windows escapeshellarg() replaces them with spaces.
        list($rc, $output) = $fs->run(Filesystem\Command::create(
            $this->phpBin,
            array_merge(self::getSafeRunArguments($fs), ['-r', "foreach ([{$names}] as \$name) { \$version = (string) phpversion(\$name); if (strlen(\$version) > 0) { echo \$version; break; } }"])
        )->withOutput(Filesystem\Command::OUTPUT_CAPTURE_STDOUT));

        return $rc === 0 ? trim($output) : '';
    }

    /**
     * @return $this
     */
    public function markExtensionAsInstalled(Extension $extension)
    {
        $names = $extension::getInstalledNames();

        return $this->addInstalledExtensions([$names[0]]);
    }

    /**
     * @param string[] $names the names of the extensions as seen by PHP
     *
     * @return $this
     */
    public function addInstalledExtensions(array $names)
    {
        return $this->setInstalledExtensions(array_merge($this->getInstalledExtensions(), $names));
    }

    /**
     * The php arguments that disable the output of startup errors and of Xdebug.
     *
     * @return list<string>
     */
    private static function getSafeRunArguments(Filesystem $fs)
    {
        return [
            '-d', 'display_startup_errors=0',
            '-d', 'error_reporting=0',
            '-d', $fs->getDirectorySeparator() === '\\' ? 'display_errors=NULL' : 'display_errors=/dev/null',
            // Xdebug3
            '-d', 'xdebug.mode=off',
            // Xdebug2
            '-d', 'xdebug.default_enable=0',
            '-d', 'xdebug.remote_autostart=0',
            '-d', 'xdebug.remote_enable=0',
            '-d', 'xdebug.remote_host=unix:///dev/null',
            '-d', 'xdebug.profiler_enable=0',
        ];
    }

    /**
     * @param string $version
     *
     * @throws \IPE\Exception\IO
     *
     * @return void
     */
    private function setVersion($version)
    {
        // The distributions add their suffixes (for example 8.1.2-1ubuntu2.14), which composer/semver doesn't accept
        $matches = null;
        if (!preg_match('/^(?<major>\d+)\.(?<minor>\d+)\.\d+/', $version, $matches)) {
            throw new Exception\IO("Unrecognized PHP version: '{$version}'");
        }
        $this->version = $version;
        $this->baseVersion = $matches[0];
        $this->majorVersion = (int) $matches['major'];
        $this->majorMinorVersion = $this->majorVersion * 100 + (int) $matches['minor'];
    }

    /**
     * Read the values of interest from the output of phpinfo(INFO_GENERAL) / php -i.
     *
     * @param string $info
     * @param string $defaultIniScanDir the value of PHP_CONFIG_FILE_SCAN_DIR
     *
     * @throws \IPE\Exception\IO
     *
     * @return void
     */
    private function parseGeneralInfo($info, $defaultIniScanDir, Filesystem $fs)
    {
        $api = self::readInfoValue($info, 'PHP API');
        if (!preg_match('/^\d+$/D', $api)) {
            throw new Exception\IO("Failed to determine the PHP API version from the general PHP info\n{$info}");
        }
        $this->apiVersion = (int) $api;
        $this->buildArchitecture = self::readInfoValue($info, 'Architecture');
        $this->compilerID = self::parseCompilerID(self::readInfoValue($info, 'PHP Extension Build'));
        $this->configureCommand = self::readInfoValue($info, 'Configure Command');
        list($this->iniScanDir, $this->iniScanDirs) = self::parseIniScanDirs(self::readInfoValue($info, 'Scan this dir for additional .ini files'), $defaultIniScanDir, $fs);
        $loadedIniFile = self::readInfoValue($info, 'Loaded Configuration File');
        $this->loadedIniFile = $loadedIniFile === '' ? '' : $fs->getRealPath($loadedIniFile);
    }

    /**
     * @param string $buildID the build ID of the extensions (ZEND_MODULE_BUILD_ID)
     *
     * @return string empty string if PHP hasn't been built with Visual C++
     *
     * @example parseCompilerID('API20240924,NTS,VS17') returns 'VS17'
     * @example parseCompilerID('API20240924,TS,debug,VS17') returns 'VS17'
     * @example parseCompilerID('API20240924,NTS') returns ''
     */
    private static function parseCompilerID($buildID)
    {
        foreach (explode(',', $buildID) as $part) {
            if (preg_match('/^V[CS]\d+$/D', $part)) {
                return $part;
            }
        }

        return '';
    }

    /**
     * The PHP_INI_SCAN_DIR environment variable may contain a list of directories, where an empty one is the directory PHP has been compiled with.
     * We write to the directory PHP has been compiled with if it's in the list, otherwise to the first existing one.
     *
     * @param string $scanDirs
     * @param string $defaultScanDir the value of PHP_CONFIG_FILE_SCAN_DIR
     *
     * @throws \IPE\Exception\IO
     *
     * @return array{string, list<non-empty-string>} the directory where to write (empty string if PHP doesn't scan any directory), and all the scanned directories
     *
     * @see https://www.php.net/manual/en/configuration.file.php#configuration.file.scan
     */
    private static function parseIniScanDirs($scanDirs, $defaultScanDir, Filesystem $fs)
    {
        if ($scanDirs === '') {
            return ['', []];
        }
        $default = $defaultScanDir === '' ? '' : self::normalizeDirectory($defaultScanDir, $fs);
        $directories = [];
        foreach (explode($fs->getPathSeparator(), $scanDirs) as $directory) {
            $directory = $directory === '' ? $default : self::normalizeDirectory($directory, $fs);
            if ($directory !== '' && !in_array($directory, $directories, true)) {
                $directories[] = $directory;
            }
        }
        if ($directories === []) {
            return ['', []];
        }
        if ($default !== '' && in_array($default, $directories, true)) {
            return [$default, $directories];
        }
        foreach ($directories as $directory) {
            if ($fs->exists($directory)) {
                return [$directory, $directories];
            }
        }

        return [$directories[0], $directories];
    }

    /**
     * Paths are normalized because PHP may have been launched through a symlink.
     *
     * @param non-empty-string $directory
     *
     * @throws \IPE\Exception\IO
     *
     * @return non-empty-string
     */
    private static function normalizeDirectory($directory, Filesystem $fs)
    {
        return $fs->exists($directory) ? $fs->getRealPath($directory) : $directory;
    }

    /**
     * @param string $info
     * @param non-empty-string $label
     *
     * @return string empty string if the label is missing, or if its value is "(none)"
     */
    private static function readInfoValue($info, $label)
    {
        $matches = null;
        if (!preg_match('/^' . preg_quote($label, '/') . '\s*=>\s*(?<value>.*?)\s*$/m', $info, $matches)) {
            return '';
        }

        return $matches['value'] === '(none)' ? '' : $matches['value'];
    }

    /**
     * @param string[] $value
     *
     * @return $this
     */
    protected function setInstalledExtensions(array $value)
    {
        $value = array_map('trim', $value);
        $value = array_filter($value, static function ($line) { return $line !== ''; });
        $value = array_unique($value, SORT_STRING);
        natcasesort($value);
        $this->installedExtensions = array_values($value);

        return $this;
    }
}
