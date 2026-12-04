<?php

namespace IPE\Extension;

use IPE\Exception;
use IPE\Option;

/**
 * An asked extension after it has been resolved: its source code is in a local directory.
 */
final class Resolved
{
    /**
     * @public
     * @var string
     */
    const ORIGIN_PECL = 'pecl';

    /**
     * @public
     * @var string
     */
    const ORIGIN_COMPOSER = 'composer';

    /**
     * @public
     * @var string
     */
    const ORIGIN_BUNDLED = 'bundled';

    /**
     * @public
     * @var string
     */
    const ORIGIN_DIRECTORY = 'directory';

    /**
     * @public
     * @var string
     */
    const ORIGIN_URL = 'url';

    /**
     * @public
     * @var string
     */
    const ORIGIN_BINARY = 'binary';

    /**
     * @public
     * @var string
     */
    const ORIGIN_VENDOR_ARCHIVE = 'vendor archive';

    /**
     * Already installed, but disabled: the path is its ini file.
     *
     * @public
     * @var string
     */
    const ORIGIN_DISABLED = 'disabled';

    /**
     * Available as a package of the system packager: the path is the argument that installs it.
     *
     * @public
     * @var string
     */
    const ORIGIN_SYSTEM_PACKAGE = 'system package';

    /**
     * @var \IPE\Extension|null
     */
    private $knownExtension;

    /**
     * @var non-empty-string
     */
    private $path;

    /**
     * @var string
     */
    private $version;

    /**
     * @var non-empty-string
     */
    private $origin;

    /**
     * @var \IPE\Extension\Manifest|null
     */
    private $manifest;

    /**
     * @var \IPE\Option\Values
     */
    private $optionValues;

    /**
     * @var \IPE\Extension\GitSource|null
     */
    private $gitSource;

    /**
     * @var bool
     */
    private $asked = true;

    /**
     * @var list<non-empty-string>
     */
    private $requiredBy = [];

    /**
     * @var string
     */
    private $upgradedFrom = '';

    /**
     * @param \IPE\Extension|null $knownExtension
     * @param non-empty-string $path the directory containing the extension source code (the ini file for ORIGIN_DISABLED, the argument that installs the package for ORIGIN_SYSTEM_PACKAGE)
     * @param string $version the extension version (empty string if unknown)
     * @param non-empty-string $origin one of the ORIGIN_* constants
     * @param \IPE\Extension\Manifest|null $manifest the manifest found in the source code directory (if any)
     * @param \IPE\Option\Values|null $optionValues the validated option values (null for no options)
     *
     * @throws \IPE\Exception\InvalidArgument
     */
    public function __construct($knownExtension, $path, $version, $origin, $manifest = null, $optionValues = null)
    {
        if (!in_array($origin, self::getOrigins(), true)) {
            throw new Exception\InvalidArgument('Invalid $origin');
        }
        $this->knownExtension = $knownExtension;
        $this->path = $path;
        $this->version = $version;
        $this->origin = $origin;
        $this->manifest = $manifest;
        $this->optionValues = $optionValues === null ? new Option\Values() : $optionValues;
    }

    /**
     * @return non-empty-list<non-empty-string>
     */
    public static function getOrigins()
    {
        return [
            self::ORIGIN_PECL,
            self::ORIGIN_COMPOSER,
            self::ORIGIN_BUNDLED,
            self::ORIGIN_DIRECTORY,
            self::ORIGIN_URL,
            self::ORIGIN_BINARY,
            self::ORIGIN_VENDOR_ARCHIVE,
            self::ORIGIN_DISABLED,
            self::ORIGIN_SYSTEM_PACKAGE,
        ];
    }

    /**
     * Create a copy of this instance, with another source code directory and other option values.
     *
     * @param non-empty-string $path
     *
     * @return self
     */
    public function withSource($path, Option\Values $optionValues)
    {
        $result = clone $this;
        $result->path = $path;
        $result->optionValues = $optionValues;

        return $result;
    }

    /**
     * Create a copy of this instance, saying where its source code comes from.
     *
     * @return self
     */
    public function withGitSource(GitSource $value)
    {
        $result = clone $this;
        $result->gitSource = $value;

        return $result;
    }

    /**
     * @return \IPE\Extension\GitSource|null NULL if the git submodules are not a concern (for example, the PECL archives include them)
     */
    public function getGitSource()
    {
        return $this->gitSource;
    }

    /**
     * Create a copy of this instance, saying why it must be installed.
     *
     * @param bool $asked false if the extension must be installed only because other extensions require it
     * @param list<non-empty-string> $requiredBy the names of the extensions that require it
     *
     * @return self
     */
    public function withRequirers($asked, array $requiredBy)
    {
        $result = clone $this;
        $result->asked = $asked;
        $result->requiredBy = $requiredBy;

        return $result;
    }

    /**
     * Create a copy of this instance, saying that it replaces an installed version of the extension.
     *
     * @param non-empty-string $version the installed version
     *
     * @return self
     */
    public function withUpgradedFrom($version)
    {
        $result = clone $this;
        $result->upgradedFrom = $version;

        return $result;
    }

    /**
     * Get the installed version that this extension replaces (the ini file that enables it is left untouched).
     *
     * @return string empty string if the extension is not installed yet
     */
    public function getUpgradedFrom()
    {
        return $this->upgradedFrom;
    }

    /**
     * Get the handle of the known extension, or the name declared in the manifest (empty string if unknown).
     *
     * @return string
     */
    public function getName()
    {
        $knownExtension = $this->knownExtension;
        if ($knownExtension !== null) {
            return $knownExtension::getHandle();
        }

        return $this->manifest === null ? '' : $this->manifest->getExtensionName();
    }

    /**
     * Has the extension been asked (false if it must be installed only because other extensions require it)?
     *
     * @return bool
     */
    public function isAsked()
    {
        return $this->asked;
    }

    /**
     * Get the names of the extensions that require this extension.
     *
     * @return list<non-empty-string>
     */
    public function getRequiredBy()
    {
        return $this->requiredBy;
    }

    /**
     * Get the extension known to IPE (null for unknown extensions).
     *
     * @return \IPE\Extension|null
     */
    public function getKnownExtension()
    {
        return $this->knownExtension;
    }

    /**
     * Get the directory containing the extension source code.
     *
     * @return non-empty-string
     */
    public function getPath()
    {
        return $this->path;
    }

    /**
     * Get the extension version (empty string if unknown).
     *
     * @return string
     */
    public function getVersion()
    {
        return $this->version;
    }

    /**
     * @return non-empty-string one of the ORIGIN_* constants
     */
    public function getOrigin()
    {
        return $this->origin;
    }

    /**
     * Get the manifest found in the source code directory (if any).
     *
     * @return \IPE\Extension\Manifest|null
     */
    public function getManifest()
    {
        return $this->manifest;
    }

    /**
     * @return \IPE\Option\Values
     */
    public function getOptionValues()
    {
        return $this->optionValues;
    }

    /**
     * Get the options that users can specify: the ones declared by IPE, then the ones declared by the manifest.
     *
     * @return list<\IPE\Option> without duplicated names (the options declared by IPE win)
     */
    public function getDeclaredOptions()
    {
        $options = [];
        $known = $this->knownExtension;
        if ($known instanceof DeclaresOptions) {
            $options = $known::getOptions();
        }
        if ($this->manifest !== null) {
            foreach ($this->manifest->getConfigureOptions() as $option) {
                // The default values of the manifests of the bundled extensions are sometimes wrong (for example --with-mysql=autodetect): the configure scripts know better
                $options[] = $this->origin === self::ORIGIN_BUNDLED ? new Option\ConfigureOption($option->getName(), $option->getDescription(), $option->needsValue()) : $option;
            }
        }
        $result = [];
        foreach ($options as $option) {
            if (!isset($result[$option->getName()])) {
                $result[$option->getName()] = $option;
            }
        }

        return array_values($result);
    }

    /**
     * Is this extension known with the specified handle or name?
     *
     * @param string $name
     *
     * @return bool
     */
    public function hasName($name)
    {
        $names = $this->manifest === null ? [] : [$this->manifest->getExtensionName()];
        $knownExtension = $this->knownExtension;
        if ($knownExtension !== null) {
            $names = array_merge($names, [$knownExtension::getHandle()], $knownExtension::getInstalledNames());
        }
        foreach ($names as $candidate) {
            if (strcasecmp($candidate, $name) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string
     */
    public function __toString()
    {
        $result = $this->getName();
        if ($result === '') {
            $result = 'unknown extension';
        }
        if ($this->version !== '') {
            $result .= " {$this->version}";
        }
        switch ($this->origin) {
            case self::ORIGIN_DIRECTORY:
                return "{$result} (from {$this->path})";
            case self::ORIGIN_BUNDLED:
                return "{$result} (bundled in PHP)";
            case self::ORIGIN_DISABLED:
                return "{$result} (installed but disabled)";
            case self::ORIGIN_SYSTEM_PACKAGE:
                return "{$result} (from the system package {$this->path})";
            default:
                return "{$result} (from {$this->origin})";
        }
    }
}
