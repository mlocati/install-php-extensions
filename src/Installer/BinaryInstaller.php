<?php

namespace IPE\Installer;

use IPE\Exception;
use IPE\Extension;
use IPE\Extension\Resolved;
use IPE\Filesystem;
use IPE\PHPInfo;

/**
 * Installs a resolved extension that's available in binary form.
 */
final class BinaryInstaller
{
    /**
     * @var \IPE\PHPInfo
     */
    private $php;

    /**
     * @var \IPE\Filesystem
     */
    private $fs;

    /**
     * @var \IPE\Installer\BuildTools
     */
    private $buildTools;

    /**
     * @var \IPE\Installer\BuildOptions
     */
    private $buildOptions;

    /**
     * @var \IPE\Logger
     */
    private $logger;

    public function __construct(PHPInfo $php, Filesystem $fs, BuildTools $buildTools, BuildOptions $buildOptions, \IPE\Logger $logger)
    {
        $this->php = $php;
        $this->fs = $fs;
        $this->buildTools = $buildTools;
        $this->buildOptions = $buildOptions;
        $this->logger = $logger;
    }

    /**
     * Check if the debug symbols are removed from the modules (so the strip command is needed).
     *
     * @return bool
     */
    public function stripsModules()
    {
        return $this->buildOptions->getType() === BuildOptions::TYPE_OPTIMIZED;
    }

    /**
     * @throws \IPE\Exception\InvalidArgument if the extension is not available in binary form
     * @throws \IPE\Exception\UnsupportedOS
     * @throws \IPE\Exception\IO
     *
     * @return \IPE\Installer\CompiledExtension|null NULL if the installer of the vendor already enabled the extension
     */
    public function install(Resolved $resolved)
    {
        $extension = $resolved->getKnownExtension();
        if ($extension === null) {
            throw new Exception\InvalidArgument("{$resolved} is not available in binary form");
        }
        $moduleName = $extension::getHandle();
        $modulePath = "{$this->php->getExtensionDir()}/{$moduleName}.so";
        $context = new Extension\BuildContext($resolved->getPath(), $resolved->getVersion(), $resolved->getOptionValues(), $this->buildOptions);
        if ($extension instanceof Extension\ProvidesBinaryInstaller) {
            $extension->runBinaryInstaller($context);
            $this->stripSymbols($modulePath, $resolved->getPath());

            return null;
        }
        if ($extension instanceof Extension\BuildsModule) {
            $source = $extension->buildModule($context, $this->buildTools);
            if ($source !== $modulePath) {
                $this->copyModule($source, $modulePath);
            }
            $this->stripSymbols($modulePath, $resolved->getPath());

            return new CompiledExtension($resolved, $moduleName, $modulePath, false, $extension instanceof Extension\ProvidesIniSettings ? $extension->getIniSettings() : '');
        }
        if (!$extension instanceof Extension\ProvidesBinaryModule) {
            throw new Exception\InvalidArgument("{$resolved} is not available in binary form");
        }
        $source = $extension->findBinaryModule($resolved->getPath(), $resolved->getVersion());
        if ($source === '') {
            throw new Exception\IO("Failed to find the module of {$resolved}");
        }
        $this->copyModule($source, $modulePath);
        $extension->postProcessBinaryModule($modulePath);
        $this->stripSymbols($modulePath, $resolved->getPath());

        return new CompiledExtension($resolved, $moduleName, $modulePath, $extension->isZendExtension(), $extension->getBinaryIniSettings($context));
    }

    /**
     * The extension directory may not exist yet (for example on Wolfi, if no extension package is installed).
     *
     * @param non-empty-string $source
     * @param non-empty-string $modulePath
     *
     * @throws \IPE\Exception\IO
     *
     * @return void
     */
    private function copyModule($source, $modulePath)
    {
        $directory = $this->php->getExtensionDir();
        if (!$this->fs->isDirectory($directory)) {
            $this->fs->createDirectory($directory, 0755);
        }
        $this->fs->copyFile($source, $modulePath);
    }

    /**
     * Remove the debug symbols from the module, to reduce its size.
     *
     * @param non-empty-string $modulePath
     * @param non-empty-string $workingDirectory
     *
     * @throws \IPE\Exception\IO
     *
     * @return void
     */
    private function stripSymbols($modulePath, $workingDirectory)
    {
        if (!$this->stripsModules() || !$this->fs->isFile($modulePath)) {
            return;
        }
        if ($this->buildTools->getStrip() === '') {
            $this->logger->warning('The strip command is not available: the debug symbols will be kept in the module');

            return;
        }
        $this->buildTools->stripModule($modulePath, $workingDirectory);
    }
}
