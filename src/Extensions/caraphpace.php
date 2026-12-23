<?php

namespace IPE\Extensions;

use IPE\Architecture;
use IPE\Exception;
use IPE\Extension;
use IPE\OS;

/**
 * @see https://caraphpace.dev/docs/install
 */
final class caraphpace extends Extension\PrecompiledExtension implements Extension\RequiresBinaryArchiveCredentials
{
    /**
     * @public
     * @var string
     */
    const HANDLE = 'caraphpace';

    /**
     * @public
     * @var string
     */
    const TOKEN_VARIABLE = 'CARAPHPACE_TOKEN';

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
        return ['8.4', '8.5', '8.6'];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension::getInstalledNames()
     */
    public static function getInstalledNames()
    {
        return [
            'caraphpace',
        ];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\RequiresBinaryArchiveCredentials::getBinaryArchiveHeaders()
     */
    public function getBinaryArchiveHeaders()
    {
        $token = trim((string) getenv(self::TOKEN_VARIABLE));
        if ($token === '') {
            throw new Exception\UnsupportedExtension('To install CaraPHPace, set the ' . self::TOKEN_VARIABLE . ' environment variable to an access token (you can create it at https://caraphpace.dev/account)');
        }

        return ['Authorization' => "Bearer {$token}"];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\AvailableAsBinary::getBinaryArchiveURL()
     */
    public function getBinaryArchiveURL($versionRequirements)
    {
        $this->checkExactVersion($versionRequirements);
        $query = [
            'php' => $this->php->getBaseVersion(),
            'arch' => $this->php->getArchitecture()->map([
                Architecture::X64 => 'amd64',
                Architecture::ARM64 => 'arm64',
            ], true),
            'zts' => $this->php->isThreadSafe() ? '1' : '0',
        ];
        if ($this->os instanceof OS\MacOS) {
            $query['os'] = 'macos';
        } elseif ($this->os instanceof OS\Alpine) {
            $query['libc'] = 'musl';
        } elseif ($this->os instanceof OS\Posix\DebianLike || $this->os instanceof OS\Posix\RHELLike || $this->os instanceof OS\Posix\WolfiLike) {
            $query['libc'] = 'glibc';
        } else {
            throw new Exception\UnsupportedOS("CaraPHPace can't be installed on {$this->os->getDisplayName()}");
        }
        if ($versionRequirements !== '') {
            $query['version'] = "v{$versionRequirements}";
        }

        return 'https://caraphpace.dev/api/loader?' . http_build_query($query, '', '&');
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\ProvidesBinaryModule::findBinaryModule()
     */
    public function findBinaryModule($rootDir, $versionRequirements)
    {
        $fs = $this->os->getFilesystem();
        $module = $rootDir . $fs->getDirectorySeparator() . 'caraphpace.so';

        return $fs->isFile($module) ? $module : '';
    }
}
