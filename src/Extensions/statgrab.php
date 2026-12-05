<?php

namespace IPE\Extensions;

use IPE\Exception;
use IPE\Extension;
use IPE\Filesystem\Command;
use IPE\Installer\BuildTools;
use IPE\Option;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies;

/**
 * Except on macOS, compiles the libstatgrab bundled in the Composer packages (the system one returns no network and filesystem statistics when PHP links oniguruma).
 */
final class statgrab extends Extension implements
    Extension\AvailableAsComposerPackage,
    Extension\AvailableOnPECL,
    Extension\DeclaresDefaultVersion,
    Extension\DeclaresThreadSafetySupport,
    Extension\DeclaresUnsupportedEnvironments,
    Extension\PatchesSourceCode,
    Extension\ProvidesConfigureArguments,
    Extension\RequiresSystemDependencies,
    Extension\RestrictsVersions
{
    /**
     * @public
     * @var string
     */
    const HANDLE = 'statgrab';

    /**
     * @var \IPE\Installer\BuildTools
     */
    private $buildTools;

    public function __construct(PHPInfo $php, OS $os, BuildTools $buildTools)
    {
        parent::__construct($php, $os);
        $this->buildTools = $buildTools;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension::getHandle()
     */
    public static function getHandle()
    {
        return self::HANDLE;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension::getSupportedPHPVersions()
     */
    public static function getSupportedPHPVersions()
    {
        return ['8.0', '8.1', '8.2', '8.3', '8.4', '8.5', '8.6'];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\DeclaresUnsupportedEnvironments::getUnsupportedEnvironments()
     */
    public static function getUnsupportedEnvironments()
    {
        return [
            'alpine3.12..3.16' => 'the extension can\'t be compiled with the compiler or the libraries of this system',
        ];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension::getInstalledNames()
     */
    public static function getInstalledNames()
    {
        return ['statgrab'];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\AvailableAsComposerPackage::getComposerPackageName()
     */
    public static function getComposerPackageName()
    {
        return 'iliaal/statgrab';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\AvailableOnPECL::getPECLHandle()
     */
    public static function getPECLHandle()
    {
        return 'statgrab';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\AvailableOnPECL::getPECLCategory()
     */
    public static function getPECLCategory()
    {
        return 'System';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\DeclaresDefaultVersion::getDefaultVersionRequirements()
     */
    public function getDefaultVersionRequirements()
    {
        return $this->php->getMajorMinorVersion() <= 704 ? '0.6.0' : '';
    }

    /**
     * {@inheritdoc}
     *
     * The Composer packages declare no ZTS support: PIE can't compile the bundled libstatgrab.
     *
     * @see \IPE\Extension\DeclaresThreadSafetySupport::supportsZTS()
     */
    public function supportsZTS()
    {
        return !$this->os instanceof OS\MacOS;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\DeclaresThreadSafetySupport::supportsNTS()
     */
    public function supportsNTS()
    {
        return true;
    }

    /**
     * {@inheritdoc}
     *
     * The PECL packages don't include the bundled libstatgrab.
     *
     * @see \IPE\Extension\RestrictsVersions::canUseVersion()
     */
    public function canUseVersion($origin, $version)
    {
        return $origin !== Extension\Resolved::ORIGIN_PECL || $this->os instanceof OS\MacOS;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\RequiresSystemDependencies::getRequiredSystemDependencies()
     */
    public function getRequiredSystemDependencies($version, Option\Values $options)
    {
        if ($this->os instanceof OS\MacOS) {
            return [SystemDependencies\libstatgrab::HANDLE];
        }

        // autoreconf needs automake and libtool; musl needs the kernel headers
        return [SystemDependencies\automake::HANDLE, SystemDependencies\libtool::HANDLE, SystemDependencies\linuxheaders::HANDLE];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\PatchesSourceCode::patchSourceCode()
     */
    public function patchSourceCode(Extension\BuildContext $context)
    {
        if ($this->os instanceof OS\MacOS) {
            return;
        }
        $fs = $this->os->getFilesystem();
        $directory = "{$context->getSourceDirectory()}/vendor/libstatgrab";
        if (!$fs->isFile("{$directory}/configure.ac")) {
            throw new Exception\IO("The source code of statgrab {$context->getVersion()} doesn't include libstatgrab");
        }
        // Wolfi has pkg.m4 only in a development package: use the one of PHP
        $phpBuildDirectory = $this->buildTools->getPHPBuildDirectory();
        if ($phpBuildDirectory !== '' && $fs->isFile("{$phpBuildDirectory}/pkg.m4") && !$fs->isFile("{$directory}/m4/pkg.m4")) {
            if (!$fs->isDirectory("{$directory}/m4")) {
                $fs->createDirectory("{$directory}/m4");
            }
            $fs->copyFile("{$phpBuildDirectory}/pkg.m4", "{$directory}/m4/pkg.m4");
        }
        $make = $this->buildTools->getMake();
        $steps = [
            ['autoreconf', ['-fi']],
            ['./configure', ['--enable-static', '--disable-shared', '--without-ncurses', '--with-pic']],
            [$make, ['-j' . $this->buildTools->getParallelJobs($context->getBuildOptions())]],
        ];
        foreach ($steps as $step) {
            list($rc) = $fs->run(Command::create($step[0], $step[1])->withWorkingDirectory($directory)->withOutput(Command::OUTPUT_SHOW));
            if ($rc !== 0) {
                throw new Exception\IO("Failed to compile the bundled libstatgrab: {$step[0]} failed with exit code {$rc}");
            }
        }
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\ProvidesConfigureArguments::getConfigureArguments()
     */
    public function getConfigureArguments(Extension\BuildContext $context)
    {
        return $this->os instanceof OS\MacOS ? [] : ['--with-statgrab=bundled'];
    }
}
