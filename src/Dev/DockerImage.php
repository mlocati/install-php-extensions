<?php

namespace IPE\Dev;

use IPE\Architecture;

/**
 * A Docker image where install-php-extensions can be tested.
 *
 * @internal
 */
final class DockerImage implements TestEnvironment
{
    /**
     * @var non-empty-string
     */
    private $name;

    /**
     * @var non-empty-string
     */
    private $os;

    /**
     * @var non-empty-string
     */
    private $phpVersion;

    /**
     * @var bool
     */
    private $zts;

    /**
     * @var bool
     */
    private $rc;

    /**
     * @var string
     */
    private $baseImage;

    /**
     * @var list<non-empty-string>
     */
    private $setupCommands;

    /**
     * @var string
     */
    private $phpBinary;

    /**
     * @var non-empty-list<string>
     */
    private $architectures;

    /**
     * @param non-empty-string $name eg 'php:8.4-cli-alpine3.21'
     * @param non-empty-string $os eg 'alpine3.21'
     * @param non-empty-string $phpVersion major.minor
     * @param bool $zts
     * @param bool $rc
     * @param string $baseImage empty string to pull $name, otherwise $name is built locally from this image
     * @param list<non-empty-string> $setupCommands the shell commands that build the image from $baseImage
     * @param string $phpBinary empty string for 'php'
     * @param non-empty-list<string>|null $architectures the architectures the image is available for (NULL for all the ones we test: x64 and ARM64)
     */
    public function __construct($name, $os, $phpVersion, $zts, $rc, $baseImage = '', array $setupCommands = [], $phpBinary = '', $architectures = null)
    {
        $this->name = $name;
        $this->os = $os;
        $this->phpVersion = $phpVersion;
        $this->zts = $zts;
        $this->rc = $rc;
        $this->baseImage = $baseImage;
        $this->setupCommands = $setupCommands;
        $this->phpBinary = $phpBinary;
        $this->architectures = $architectures === null ? [Architecture::X64, Architecture::ARM64] : $architectures;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Dev\TestEnvironment::getName()
     */
    public function getName()
    {
        return $this->name;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Dev\TestEnvironment::getOS()
     */
    public function getOS()
    {
        return $this->os;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Dev\TestEnvironment::getPHPVersion()
     */
    public function getPHPVersion()
    {
        return $this->phpVersion;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Dev\TestEnvironment::isZTS()
     */
    public function isZTS()
    {
        return $this->zts;
    }

    /**
     * @return bool true if the PHP version has not been released yet
     */
    public function isRC()
    {
        return $this->rc;
    }

    /**
     * @return string empty string if the image must be pulled, otherwise the image to build it from
     */
    public function getBaseImage()
    {
        return $this->baseImage;
    }

    /**
     * @return list<non-empty-string> the shell commands that build the image from getBaseImage()
     */
    public function getSetupCommands()
    {
        return $this->setupCommands;
    }

    /**
     * @return non-empty-string eg 'php' or 'php84'
     */
    public function getPHPBinary()
    {
        return $this->phpBinary === '' ? 'php' : $this->phpBinary;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Dev\TestEnvironment::getArchitectures()
     */
    public function getArchitectures()
    {
        return $this->architectures;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Dev\TestEnvironment::getDefaultArchitecture()
     */
    public function getDefaultArchitecture()
    {
        return Architecture::X64;
    }

    /**
     * {@inheritdoc}
     *
     * When PHP is installed by the system packager, also with --system-packages=never.
     *
     * @see \IPE\Dev\TestEnvironment::getInstallationsPerExtension()
     */
    public function getInstallationsPerExtension()
    {
        return $this->baseImage === '' ? 1 : 2;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Dev\TestEnvironment::getRunsOn()
     */
    public function getRunsOn($architecture)
    {
        return $architecture === Architecture::ARM64 ? 'ubuntu-24.04-arm' : 'ubuntu-latest';
    }
}
