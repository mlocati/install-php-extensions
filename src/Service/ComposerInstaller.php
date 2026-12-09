<?php

namespace IPE\Service;

use IPE\Exception;
use IPE\Filesystem\Command;
use IPE\Filesystem\Downloader;
use IPE\OS;
use IPE\PHPInfo;
use IPE\Traits;

final class ComposerInstaller
{
    use Traits\WarningCatcher;

    /**
     * @var \IPE\Logger
     */
    private $logger;

    /**
     * @private
     * @var string
     */
    const INSTALLER_URL = 'https://getcomposer.org/installer';

    /**
     * @private
     * @var string
     */
    const INSTALLERHASH_URL = 'https://composer.github.io/installer.sig';

    /**
     * @private
     * @var string
     */
    const SIGNATURE_HASH = 'sha384';

    /**
     * @var \IPE\Filesystem\Downloader
     */
    private $downloader;

    /**
     * @var \IPE\OS
     */
    private $os;

    /**
     * @var \IPE\PHPInfo
     */
    private $php;

    /**
     * @var \IPE\Service\PHPScript
     */
    private $phpScript;

    public function __construct(Downloader $downloader, OS $os, PHPInfo $php, PHPScript $phpScript, \IPE\Logger $logger)
    {
        $this->logger = $logger;
        $this->downloader = $downloader;
        $this->os = $os;
        $this->php = $php;
        $this->phpScript = $phpScript;
    }

    /**
     * @param string $installPath
     * @param string $version
     *
     * @throws \IPE\Exception\InvalidArgument
     * @throws \IPE\Exception\IO
     *
     * @return void
     */
    public function install($installPath = '', $version = '')
    {
        $this->logger->info('# Installing Composer');
        $fs = $this->os->getFilesystem();
        if ($installPath === '') {
            $already = $fs->resolveCommand('composer');
            $dir = '';
            $file = '';
        } else {
            list($dir, $file) = $this->resolveInstallPath($installPath);
            $already = $fs->isFile($dir . $fs->getDirectorySeparator() . $file) ? $dir . $fs->getDirectorySeparator() . $file : '';
        }
        if ($already !== '') {
            if ($version === '' || $version === 'stable') {
                $this->logger->notice('Composer is already installed to ' . $already);
                $fs->run($this->createComposerCommand($already, $installPath !== '', ['--version'])->withOutput(Command::OUTPUT_SHOW));

                return;
            }
            $alreadyVersion = $this->getInstalledVersion($already, $installPath !== '');
            if ($alreadyVersion === '') {
                $this->logger->warning("Failed to detect the version of the Composer installed to {$already}: installing Composer {$version}");
            } elseif (self::isVersionCompatible($alreadyVersion, $version)) {
                $this->logger->notice("Composer {$alreadyVersion} is already installed to {$already}");

                return;
            } else {
                $this->logger->notice("Composer {$alreadyVersion} is installed to {$already}, but version {$version} has been requested");
            }
        }
        if ($installPath === '') {
            list($dir, $file) = $this->resolveInstallPath($installPath);
        }
        $vol = $fs->createVolatileDirectory();
        $installer = $vol->getPath() . '/installer';
        $this->downloader->saveAs(self::INSTALLER_URL, $installer);
        $versionArgument = $this->resolveVersionArgument($version, $installer);
        $this->checkInstallerHash($installer);
        list($rc) = $fs->run($this->phpScript->createCommand($installer, array_merge([
            "--install-dir={$dir}",
            "--filename={$file}",
        ], $versionArgument))->withOutput(Command::OUTPUT_SHOW));
        if ($rc !== 0) {
            throw new Exception\IO('Composer Installer failed');
        }
        if ($this->os instanceof OS\Windows) {
            $this->createWindowsBat($dir, $file);
        }
        if ($already !== '' && $installPath === '') {
            $installed = $dir . $fs->getDirectorySeparator() . $file;
            $resolved = $fs->resolveCommand('composer');
            if ($resolved === '' || $fs->getRealPath($resolved) !== $installed) {
                $this->logger->warning("Composer has been installed to {$installed}, but the composer command runs {$resolved} (check the PATH environment variable)");
            }
        }
    }

    /**
     * @param non-empty-string $path
     * @param bool $isScript true to run it with PHP (for example composer.phar on Windows)
     * @param list<string> $arguments
     *
     * @return \IPE\Filesystem\Command
     */
    private function createComposerCommand($path, $isScript, array $arguments)
    {
        return $isScript ? $this->phpScript->createCommand($path, $arguments) : Command::create($path, $arguments);
    }

    /**
     * @param non-empty-string $path
     * @param bool $isScript true to run it with PHP (for example composer.phar on Windows)
     *
     * @throws \IPE\Exception\IO
     *
     * @return string empty string if it can't be detected
     */
    private function getInstalledVersion($path, $isScript)
    {
        $command = $this->createComposerCommand($path, $isScript, ['--no-ansi', '--no-interaction', '--version'])
            ->withEnvironment(['COMPOSER_ALLOW_SUPERUSER' => '1'])
            ->withOutput(Command::OUTPUT_CAPTURE_STDOUT)
        ;
        list($rc, $output) = $this->os->getFilesystem()->run($command);
        $match = null;
        if ($rc !== 0 || !preg_match('/^Composer (?:version )?(?<version>\d+\.\d+\.\d+\S*)/m', $output, $match)) {
            return '';
        }

        return $match['version'];
    }

    /**
     * @param string $installed like '2.11.3'
     * @param non-empty-string $requested the value of the version option, except stable (see resolveVersionArgument())
     *
     * @return bool
     */
    private static function isVersionCompatible($installed, $requested)
    {
        if (preg_match('/^\d+\.\d+\.\d+.*/', $requested)) {
            return $installed === $requested;
        }
        if (preg_match('/^\d+(\.\d+)?$/D', $requested)) {
            return strpos($installed, "{$requested}.") === 0;
        }

        return false;
    }

    /**
     * @param string $installPath
     *
     * @throws \IPE\Exception\InvalidArgument
     * @throws \IPE\Exception\IO
     *
     * @return array{non-empty-string, non-empty-string} the directory and the file name
     */
    private function resolveInstallPath($installPath)
    {
        $fs = $this->os->getFilesystem();
        if ($installPath === '') {
            if ($this->os instanceof OS\Posix) {
                $dir = '/usr/local/bin';
                if (!$fs->isDirectory($dir)) {
                    // For example, the Chainguard images don't have it, but they have it in PATH
                    $path = getenv('PATH');
                    if (!is_string($path) || !preg_match('#(^|:)/usr/local/bin/?($|:)#D', $path)) {
                        throw new Exception\InvalidArgument("The Composer install path must be specified, since {$dir} doesn't exist and it's not in the PATH environment variable");
                    }
                    $fs->createDirectory($dir, 0755);
                }
                $dir = $fs->getRealPath($dir);
                $file = 'composer';
            } elseif ($this->os instanceof OS\Windows) {
                throw new Exception\InvalidArgument('The Composer install path must be specified on Windows');
            } else {
                throw new Exception\InvalidArgument('The Composer install path must be specified on Operating System of class' . get_class($this->os));
            }
        } elseif ($fs->isDirectory($installPath)) {
            $dir = $fs->getRealPath($installPath);
            $file = $this->os instanceof OS\Posix ? 'composer' : 'composer.phar';
        } elseif ($fs->isFile($installPath)) {
            $installPath = str_replace($fs->getDirectorySeparator(), '/', $fs->getRealPath($installPath));
            $dir = $fs->getRealPath(dirname($installPath));
            $file = basename($installPath);
        } else {
            $installPath = str_replace($fs->getDirectorySeparator(), '/', $installPath);
            $dir = dirname($installPath);
            if (!$fs->isDirectory($dir)) {
                throw new Exception\IO("Unable to find the directory '{$dir}' where Composer should be installed");
            }
            $dir = $fs->getRealPath($dir);
            if (!$fs->isWritable($dir)) {
                throw new Exception\IO("The directory '{$dir}' where Composer should be installed is not writable");
            }
            $file = basename($installPath);
        }
        if ($file === '') {
            throw new Exception\InvalidArgument("Invalid Composer install path: '{$installPath}'");
        }

        return [$dir, $file];
    }

    /**
     * @param string $version
     * @param non-empty-string $installer
     *
     * @throws \IPE\Exception\InvalidArgument
     * @throws \IPE\Exception\IO
     *
     * @return list<non-empty-string>
     */
    private function resolveVersionArgument($version, $installer)
    {
        if ($version === '' || $version === 'stable') {
            return [];
        }
        if (preg_match('/^\d+\.\d+\.\d+.*/', $version)) {
            return ['--version=' . $version];
        }
        if (preg_match('/^\d+(\.\d+)?$/D', $version)) {
            list($rc, $output) = $this->os->getFilesystem()->run(PHPCommand::create($this->php->getPHPBin(), ['-n', $installer, '--help']));
            if ($rc !== 0) {
                throw new Exception\IO("Failed to check the Composer installer options:\n{$output}");
            }
            $channels = [];
            $match = null;
            foreach (Regex::split('/[\r\n]+/', $output, -1, true) as $line) {
                $line = trim($line);
                if (preg_match('/^--(?<channel>\d+(\.\d+)?)\s/', $line, $match)) {
                    $channels[] = $match['channel'];
                }
            }
            if (in_array($version, $channels, true)) {
                return ['--' . $version];
            }
            throw new Exception\InvalidArgument("The Composer channel specification ({$version}) is not valid.\nAvailable channels are:\n- " . implode("\n- ", $channels));
        }
        throw new Exception\InvalidArgument("The Composer version specification ({$version}) is not valid");
    }

    /**
     * @param non-empty-string $installer
     *
     * @throws \IPE\Exception\IO
     *
     * @return void
     */
    private function checkInstallerHash($installer)
    {
        if (!function_exists('hash_algos') || !in_array(self::SIGNATURE_HASH, hash_algos(), true)) {
            $this->logger->warning("Composer installed won't be checked since the " . self::SIGNATURE_HASH . ' hashing algorithm is not available');

            return;
        }
        list($actual, $errorDetails) = self::wrap(static function () use ($installer) {
            return hash_file('sha384', $installer);
        }, 'hash_file');
        if ($actual === false) {
            throw new Exception\IO(self::buildErrorMessage('Failed to determing the hash of the Composer Installer', $errorDetails));
        }
        $expected = $this->downloader->getContent(self::INSTALLERHASH_URL);
        if ($actual !== $expected) {
            throw new Exception\IO("Failed to validate Composer Installer.\nExpected hash: {$expected}\nActual hash: {$actual}");
        }
    }

    /**
     * @param non-empty-string $dir
     * @param non-empty-string $pharFile
     *
     * @throws \IPE\Exception\IO
     *
     * @return void
     */
    private function createWindowsBat($dir, $pharFile)
    {
        $fs = $this->os->getFilesystem();
        if (preg_match('/.\.phar$/Di', $pharFile)) {
            $batFile = $dir . $fs->getDirectorySeparator() . substr($pharFile, 0, -5) . '.bat';
            $pharNameInBat = '"%~dpn0.phar"';
        } else {
            $batFile = $dir . $fs->getDirectorySeparator() . "{$pharFile}.bat";
            $pharNameInBat = '"%~dpn0"';
        }
        $content = '@' . $fs->escapeShellArg($this->php->getPHPBin()) . " {$pharNameInBat} %*";

        $fs->writeFile($batFile, $content);
        $this->logger->info("We also created a Windows batch file to make it easier to run Composer:\n{$batFile}");
    }
}
