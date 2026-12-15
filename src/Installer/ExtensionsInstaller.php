<?php

namespace IPE\Installer;

use IPE\Exception;
use IPE\Extension;
use IPE\Extension\Resolved;
use IPE\Installer\Report\InstalledExtension;
use IPE\OS;
use IPE\PHPInfo;
use IPE\Service\PHPSystemPackage;
use IPE\SystemDependencies;
use IPE\SystemDependency;
use IPE\SystemPackager\Packages;

/**
 * Installs resolved extensions: system packages and dependencies, compilation or binary installation, activation and cleanup.
 */
final class ExtensionsInstaller
{
    /**
     * @var \IPE\Logger
     */
    private $logger;

    /**
     * @var \IPE\OS\Posix
     */
    private $os;

    /**
     * @var \IPE\PHPInfo
     */
    private $php;

    /**
     * @var \IPE\SystemDependency\Registry
     */
    private $dependencyRegistry;

    /**
     * @var \IPE\Installer\Compiler
     */
    private $compiler;

    /**
     * @var \IPE\Installer\BinaryInstaller
     */
    private $binaryInstaller;

    /**
     * @var \IPE\Installer\VendorArchivePreparer
     */
    private $vendorArchivePreparer;

    /**
     * @var \IPE\Installer\Enabler
     */
    private $enabler;

    /**
     * @var \IPE\Extension\Asked\Resolver
     */
    private $resolver;

    /**
     * @var \IPE\Service\PHPSystemPackage
     */
    private $phpSystemPackage;

    /**
     * @var \IPE\Installer\GitSubmodules
     */
    private $gitSubmodules;

    /**
     * @var \IPE\Installer\BuildTools
     */
    private $buildTools;

    public function __construct(
        OS\Posix $os,
        PHPInfo $php,
        SystemDependency\Registry $dependencyRegistry,
        Compiler $compiler,
        BinaryInstaller $binaryInstaller,
        VendorArchivePreparer $vendorArchivePreparer,
        Enabler $enabler,
        Extension\Asked\Resolver $resolver,
        PHPSystemPackage $phpSystemPackage,
        GitSubmodules $gitSubmodules,
        BuildTools $buildTools,
        \IPE\Logger $logger
    ) {
        $this->gitSubmodules = $gitSubmodules;
        $this->buildTools = $buildTools;
        $this->logger = $logger;
        $this->os = $os;
        $this->php = $php;
        $this->dependencyRegistry = $dependencyRegistry;
        $this->compiler = $compiler;
        $this->binaryInstaller = $binaryInstaller;
        $this->vendorArchivePreparer = $vendorArchivePreparer;
        $this->enabler = $enabler;
        $this->resolver = $resolver;
        $this->phpSystemPackage = $phpSystemPackage;
    }

    /**
     * Resolve and install the asked extensions.
     *
     * @param \IPE\Extension\Asked[] $askedExtensions
     * @param array<string, array<string, string|true>> $systemDependencyOptions the keys are the handles of the system dependencies
     * @param bool $enable false to disable the extensions at the end of the installation (Enabler::enableIniFile() can enable them later)
     * @param bool $deleteSystemPackagerCache
     *
     * @throws \IPE\Exception
     *
     * @return \IPE\Installer\Report
     */
    public function installAsked(array $askedExtensions, array $systemDependencyOptions = [], $enable = true, $deleteSystemPackagerCache = true)
    {
        $state = (new State($this->php, $this->os->getFilesystem()))->withSystemDependencyOptions($systemDependencyOptions);
        try {
            return $this->install($this->resolver->resolveAskedExtensions($askedExtensions, $state), $state, $enable, $deleteSystemPackagerCache);
        } finally {
            $state->shutdown($this->logger);
        }
    }

    /**
     * @param \IPE\Extension\Resolved[] $resolvedExtensions
     * @param bool $enable false to disable the extensions at the end of the installation (Enabler::enableIniFile() can enable them later)
     * @param bool $deleteSystemPackagerCache
     *
     * @throws \IPE\Exception
     *
     * @return \IPE\Installer\Report
     */
    public function install(array $resolvedExtensions, State $state, $enable = true, $deleteSystemPackagerCache = true)
    {
        $this->addLocalPkgConfigPath($state);
        $this->dependencyRegistry->setOptions($state);
        $systemPackager = $this->os->getSystemPackager();
        $extensionPackages = [];
        $extensionPackagesByHandle = [];
        $needsPhpize = false;
        foreach ($resolvedExtensions as $resolvedExtension) {
            $origin = $resolvedExtension->getOrigin();
            if ($origin === Resolved::ORIGIN_SYSTEM_PACKAGE) {
                $extensionPackages[] = $resolvedExtension->getPath();
                $knownExtension = $resolvedExtension->getKnownExtension();
                if ($knownExtension !== null) {
                    $extensionPackagesByHandle[$knownExtension::getHandle()] = $resolvedExtension->getPath();
                }
            } elseif ($origin === Resolved::ORIGIN_BINARY) {
                $needsPhpize = $needsPhpize || $resolvedExtension->getKnownExtension() instanceof Extension\BuildsModule;
            } elseif ($origin !== Resolved::ORIGIN_DISABLED) {
                $needsPhpize = true;
            }
        }
        // Some system dependencies depend on the system packages of the extensions
        $state->setExtensionSystemPackages($extensionPackagesByHandle);
        list($buildHandles, $runtimeHandles) = $this->collectDependencyHandles($resolvedExtensions);
        $dependencies = $this->dependencyRegistry->resolveDependencies(array_merge($buildHandles, $runtimeHandles));
        $runtimeOnlyHandles = $runtimeHandles === [] ? [] : $this->dependencyRegistry->findRuntimeOnlyHandles($dependencies, $buildHandles);
        if ($runtimeOnlyHandles !== []) {
            $this->logger->debug('System dependencies needed only at runtime: ' . implode(', ', $runtimeOnlyHandles));
        }
        $packages = $this->dependencyRegistry->collectSystemPackages($dependencies, $state, $runtimeOnlyHandles);
        $dependencyPackages = array_merge($packages->getPersistent(), $packages->getVolatile());
        if ($extensionPackages !== []) {
            $packages = $packages->merge(new Packages($extensionPackages));
        }
        if ($needsPhpize) {
            $phpizeRequirements = $systemPackager->getPhpizeRequirements();
            $developmentPackage = $this->phpSystemPackage->getDevelopmentPackage();
            if ($developmentPackage !== '') {
                $phpizeRequirements[] = $developmentPackage;
            }
            $packages = $packages->withVolatile($phpizeRequirements);
        }
        $dependencyInstaller = new DependencyInstaller($systemPackager, $this->logger);
        $installedDependencies = $dependencyInstaller->install($packages);
        $compiledLibraries = [];
        $installedExtensions = [];
        $moduleNames = [];
        try {
            self::addToEnvironment($systemPackager->getBuildEnvironment($dependencyPackages), $state);
            if ($extensionPackages !== [] && $needsPhpize) {
                $includeDir = $this->buildTools->getIncludeDir();
                if ($includeDir !== '') {
                    $fs = $this->os->getFilesystem();
                    foreach ($extensionPackages as $extensionPackage) {
                        foreach ($systemPackager->exposeExtensionHeaders($extensionPackage, $includeDir) as $createdFile) {
                            $state->registerShutdownCallback(static function () use ($fs, $createdFile) {
                                $fs->deleteFile($createdFile);
                            });
                        }
                    }
                }
            }
            foreach ($dependencies as $dependency) {
                $dependency->install($state);
                self::addToEnvironment($dependency->getBuildEnvironment(), $state);
                if ($dependency instanceof SystemDependency\CompiledLibrary && $dependency->getCompiledSourceURL() !== '') {
                    $compiledLibraries[] = new Report\CompiledLibrary($dependency::getHandle(), $dependency->getCompiledVersion(), $dependency->getCompiledSourceURL());
                }
            }
            foreach ($resolvedExtensions as $resolvedExtension) {
                list($installedExtensions[], $moduleNames[]) = $this->installExtension($resolvedExtension, $state, $enable);
            }
            foreach ($dependencies as $dependency) {
                $dependency->finalize($state);
            }
            if (!$enable) {
                foreach ($installedExtensions as $installedExtension) {
                    if ($installedExtension->getMethod() === InstalledExtension::METHOD_SYSTEM_PACKAGE) {
                        foreach (array_keys($installedExtension->getIniFiles()) as $iniFile) {
                            $this->enabler->disableIniFile($iniFile);
                        }
                    }
                }
                $enableScripts = $this->enabler->disableEnabledExtensions();
                foreach ($moduleNames as $index => $moduleName) {
                    if (isset($enableScripts[$moduleName])) {
                        $installedExtensions[$index] = $installedExtensions[$index]->withEnableScript($enableScripts[$moduleName]);
                    }
                }
            }
        } finally {
            $dependencyInstaller->cleanup($installedDependencies, $deleteSystemPackagerCache);
        }
        if ($enable) {
            $this->enabler->checkStillLoaded();
        }

        $extensions = [];
        foreach ($installedExtensions as $installedExtension) {
            $extensions[] = $this->withActualIniState($installedExtension);
        }

        return new Report($installedDependencies, $compiledLibraries, $extensions, $state->getSkippedExtensions());
    }

    /**
     * The pkg-config of RHEL-like systems doesn't look in /usr/local, where we install the libraries we compile.
     *
     * @return void
     */
    private function addLocalPkgConfigPath(State $state)
    {
        if ($this->os instanceof OS\Posix\RHELLike) {
            self::addToEnvironment(['PKG_CONFIG_PATH' => '/usr/local/lib/pkgconfig:/usr/local/lib64/pkgconfig:/usr/local/share/pkgconfig'], $state);
        }
    }

    /**
     * The values are added after the existing ones, so that the ones of the user win.
     * The environment is inherited also by the build scripts of the vendors.
     *
     * @param array<non-empty-string, non-empty-string> $variables PKG_CONFIG_PATH is separated by colons, the other variables by spaces
     *
     * @return void
     */
    private static function addToEnvironment(array $variables, State $state)
    {
        foreach ($variables as $name => $value) {
            $previous = getenv($name);
            $separator = $name === 'PKG_CONFIG_PATH' ? ':' : ' ';
            putenv("{$name}=" . (is_string($previous) && $previous !== '' ? "{$previous}{$separator}{$value}" : $value));
            $state->registerShutdownCallback(static function () use ($name, $previous) {
                putenv($previous === false ? $name : "{$name}={$previous}");
            });
        }
    }

    /**
     * @param \IPE\Extension\Resolved[] $resolvedExtensions
     *
     * @throws \IPE\Exception\IO
     * @throws \IPE\Exception\UnsupportedOS
     * @throws \IPE\Exception\SystemPackager
     *
     * @return array{list<non-empty-string>, list<non-empty-string>} the handles needed to build and install the extensions, and the handles of the libraries needed only by the modules that are not compiled (and by the system packages of the extensions)
     */
    private function collectDependencyHandles(array $resolvedExtensions)
    {
        $build = [];
        $runtime = [];
        foreach ($resolvedExtensions as $resolvedExtension) {
            $knownExtension = $resolvedExtension->getKnownExtension();
            if ($resolvedExtension->getOrigin() === Resolved::ORIGIN_SYSTEM_PACKAGE) {
                if ($knownExtension instanceof Extension\RequiresSystemDependenciesWithSystemPackage) {
                    $runtime = array_merge($runtime, $knownExtension->getSystemDependenciesWithSystemPackage());
                }
                continue;
            }
            if ($resolvedExtension->getOrigin() === Resolved::ORIGIN_DISABLED) {
                continue;
            }
            $handles = [];
            if ($knownExtension instanceof Extension\RequiresSystemDependencies) {
                $handles = $knownExtension->getRequiredSystemDependencies($resolvedExtension->getVersion(), $resolvedExtension->getOptionValues());
            }
            $manifest = $resolvedExtension->getManifest();
            if ($manifest !== null) {
                // The manifest reader strips the lib- prefix of the composer platform packages
                foreach (array_keys($manifest->getRequiredLibraries()) as $library) {
                    $handles[] = "lib-{$library}";
                }
            }
            if ($resolvedExtension->getOrigin() !== Resolved::ORIGIN_BINARY || $knownExtension instanceof Extension\BuildsModule) {
                $build = array_merge($build, $handles);
                continue;
            }
            // Modules that are not compiled don't need the development files of the libraries
            foreach ($handles as $handle) {
                if (strpos($handle, 'lib-') === 0) {
                    $runtime[] = $handle;
                } else {
                    $build[] = $handle;
                }
            }
        }
        if ($this->gitSubmodules->isGitNeeded($resolvedExtensions)) {
            $build[] = SystemDependencies\git::HANDLE;
        }

        return [$build, $runtime];
    }

    /**
     * @param bool $enable
     *
     * @throws \IPE\Exception
     *
     * @return array{\IPE\Installer\Report\InstalledExtension, string} the installed extension, and the name of the module enabled by IPE (empty string if the installer of the vendor enabled it)
     */
    private function installExtension(Resolved $resolvedExtension, State $state, $enable)
    {
        $startedAt = microtime(true);
        $knownExtension = $resolvedExtension->getKnownExtension();
        if ($resolvedExtension->getOrigin() === Resolved::ORIGIN_DISABLED && $knownExtension !== null) {
            $iniFile = $resolvedExtension->getPath();
            $this->logger->info("Enabling {$iniFile}");
            $loadedModules = $this->enabler->reenable($knownExtension, $iniFile);
            $this->logger->info('Enabled: ' . implode(', ', $loadedModules));

            return [new InstalledExtension($resolvedExtension, InstalledExtension::METHOD_ENABLED, [], null, [$iniFile => true], $loadedModules, [], microtime(true) - $startedAt), ''];
        }
        if ($resolvedExtension->getOrigin() === Resolved::ORIGIN_SYSTEM_PACKAGE && $knownExtension !== null) {
            // The package has already been installed with the system dependencies
            try {
                $loadedModules = $this->enabler->checkEnabled($knownExtension);
            } catch (Exception\IO $x) {
                // The package doesn't enable the module if the administrator disabled it before removing the package
                $disabledIniFile = $this->enabler->getDisabledIniFile($knownExtension);
                if ($disabledIniFile === '') {
                    // Some packages ship a disabled ini file (like php84-pecl-xdebug of Alpine)
                    $iniFile = $this->enabler->findIniFile($knownExtension);
                    if ($iniFile === '' || $this->enabler->isIniFileActive($iniFile)) {
                        throw $x;
                    }
                    $disabledIniFile = $iniFile;
                }
                $this->logger->info("Enabling {$disabledIniFile}");
                $loadedModules = $this->enabler->reenable($knownExtension, $disabledIniFile);
            }
            $this->logger->info('Enabled by the package: ' . implode(', ', $loadedModules));
            $iniFile = $this->enabler->findIniFile($knownExtension);

            return [new InstalledExtension($resolvedExtension, InstalledExtension::METHOD_SYSTEM_PACKAGE, [], null, $iniFile === '' ? [] : [$iniFile => true], $loadedModules, [], microtime(true) - $startedAt), ''];
        }
        if ($resolvedExtension->getOrigin() === Resolved::ORIGIN_BINARY) {
            $this->logger->info("Installing {$resolvedExtension}");
            $filesBefore = $this->listModuleAndIniFiles();
            $compiledExtension = $this->binaryInstaller->install($resolvedExtension);
            if ($compiledExtension === null) {
                if (!$enable) {
                    $this->logger->warning("The installer of the vendor of {$resolvedExtension} always enables the extension");
                }
                $loadedModules = [];
                if ($knownExtension !== null) {
                    $loadedModules = $this->enabler->checkEnabled($knownExtension);
                    $this->logger->info('Enabled by the installer of the vendor: ' . implode(', ', $loadedModules));
                }
                $moduleFiles = [];
                $iniFiles = [];
                foreach (array_keys(array_diff_key($this->listModuleAndIniFiles(), $filesBefore)) as $file) {
                    if (substr($file, -4) === '.ini') {
                        $iniFiles[$file] = true;
                    } elseif ($file !== '') {
                        $moduleFiles[] = $file;
                    }
                }

                return [new InstalledExtension($resolvedExtension, InstalledExtension::METHOD_VENDOR_INSTALLER, $moduleFiles, null, $iniFiles, $loadedModules, [], microtime(true) - $startedAt), ''];
            }
            $method = InstalledExtension::METHOD_BINARY;
        } else {
            if ($resolvedExtension->getOrigin() === Resolved::ORIGIN_VENDOR_ARCHIVE) {
                $resolvedExtension = $this->vendorArchivePreparer->prepare($resolvedExtension, $state);
            }
            $this->gitSubmodules->fetchMissing($resolvedExtension, $state);
            $this->logger->info("Compiling {$resolvedExtension}");
            $compiledExtension = $this->compiler->compile($resolvedExtension);
            $method = InstalledExtension::METHOD_COMPILED;
        }
        if ($resolvedExtension->getUpgradedFrom() !== '' && $knownExtension !== null) {
            // The ini file may have been customized: it's left untouched
            $loadedModules = $this->enabler->checkReplaced($knownExtension);
            $newVersion = $this->php->getInstalledExtensionVersion($knownExtension);
            if ($newVersion === $resolvedExtension->getUpgradedFrom()) {
                $this->logger->warning("The module {$compiledExtension->getModuleName()} has been replaced, but PHP still reports the version {$newVersion}");
            } else {
                $this->logger->info("Replaced the version {$resolvedExtension->getUpgradedFrom()} of {$compiledExtension->getModuleName()}" . ($newVersion === '' ? '' : " with the version {$newVersion}"));
            }
            $iniFile = $this->enabler->findIniFile($knownExtension);
            $installed = new InstalledExtension(
                $resolvedExtension,
                $method,
                [$compiledExtension->getModulePath()],
                $compiledExtension->isZendExtension(),
                $iniFile === '' ? [] : [$iniFile => true],
                $loadedModules,
                $compiledExtension->getConfigureArguments(),
                microtime(true) - $startedAt
            );

            return [$installed, ''];
        }
        $this->logger->info("Enabling the module {$compiledExtension->getModuleName()}");
        $loadedModules = $this->enabler->enable($compiledExtension);
        $this->logger->info('Enabled: ' . implode(', ', $loadedModules));
        $installed = new InstalledExtension(
            $resolvedExtension,
            $method,
            [$compiledExtension->getModulePath()],
            $compiledExtension->isZendExtension(),
            [$this->enabler->getIniFile($compiledExtension) => true],
            $loadedModules,
            $compiledExtension->getConfigureArguments(),
            microtime(true) - $startedAt
        );

        return [$installed, $compiledExtension->getModuleName()];
    }

    /**
     * Installers of vendors don't tell which files they create.
     *
     * @throws \IPE\Exception\IO
     *
     * @return array<string, true> the keys are the full paths of the module files in the PHP extension directory, and of the ini files in the directories scanned by PHP
     */
    private function listModuleAndIniFiles()
    {
        $fs = $this->os->getFilesystem();
        $result = [];
        $directories = [[$this->php->getExtensionDir(), '.so']];
        foreach ($this->php->getIniScanDirs() as $iniScanDir) {
            $directories[] = [$iniScanDir, '.ini'];
        }
        foreach ($directories as list($directory, $suffix)) {
            if (!$fs->isDirectory($directory)) {
                continue;
            }
            foreach ($fs->listDirectoryContents($directory) as $name) {
                if (substr($name, -strlen($suffix)) === $suffix) {
                    $result["{$directory}/{$name}"] = true;
                }
            }
        }

        return $result;
    }

    /**
     * The ini files are commented out when the extensions must not be enabled, and the installers of the vendors may create them disabled.
     *
     * @return \IPE\Installer\Report\InstalledExtension
     */
    private function withActualIniState(InstalledExtension $installed)
    {
        $iniFiles = [];
        foreach ($installed->getIniFiles() as $iniFile => $active) {
            try {
                $iniFiles[$iniFile] = $this->enabler->isIniFileActive($iniFile);
            } catch (Exception\IO $x) {
                $iniFiles[$iniFile] = $active;
            }
        }

        return $installed->withIniFiles($iniFiles);
    }
}
