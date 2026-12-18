<?php

namespace IPE\Extensions;

use IPE\Exception;
use IPE\Extension;
use IPE\Option;
use IPE\SystemDependencies;

/**
 * @see https://github.com/jvoisin/snuffleupagus
 */
final class snuffleupagus extends Extension\GitHubExtension implements
    Extension\DeclaresOptions,
    Extension\DeclaresThreadSafetySupport,
    Extension\PatchesSourceCode,
    Extension\ProvidesConfigureArguments,
    Extension\ProvidesIniSettings,
    Extension\RequiresPHPScriptArguments
{
    /**
     * @public
     * @var string
     */
    const HANDLE = 'snuffleupagus';

    /**
     * @public
     * @var string
     */
    const OPTION_ALLOW_IPE = 'allow-ipe';

    /**
     * @internal
     * @var string
     */
    const VERSION = '0.15.0';

    /**
     * The functions that IPE never uses, so they don't need exceptions.
     *
     * @var list<non-empty-string>
     */
    private static $functionsNotUsedByIPE = [
        'mail',
        'mb_send_mail',
        'move_uploaded_file',
    ];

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
        return ['7.0', '7.1', '7.2', '7.3', '7.4', '8.0', '8.1', '8.2', '8.3', '8.4', '8.5', '8.6'];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension::getInstalledNames()
     */
    public static function getInstalledNames()
    {
        return ['snuffleupagus'];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\RequiresPHPScriptArguments::getPHPScriptArguments()
     */
    public function getPHPScriptArguments()
    {
        // The default rules may block the scripts we run
        return ['-d', 'sp.configuration_file='];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\DeclaresOptions::getOptions()
     */
    public static function getOptions()
    {
        if (self::getCLIRootDir() === '') {
            return [];
        }

        return [
            new Option\CustomOption(self::OPTION_ALLOW_IPE, 'Let install-php-extensions bypass the default rules (any PHP code could do the same by using its files: delete install-php-extensions when you no longer need it)', false),
        ];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\GitHubExtension::getVendorArchiveVersion()
     */
    public function getVendorArchiveVersion($versionRequirements, Option\Values $options)
    {
        $version = parent::getVendorArchiveVersion($versionRequirements, $options);
        if ($this->php->isThreadSafe() && preg_match('/^\d+(\.\d+)*$/D', $version) && version_compare($version, '0.15.0') < 0) {
            throw new Exception\UnsupportedExtension("snuffleupagus supports the thread-safe builds of PHP since version 0.15.0 (you asked for {$version})");
        }

        return $version;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\CompiledFromVendorArchive::prepareVendorSource()
     */
    public function prepareVendorSource(Extension\BuildContext $context)
    {
        $rootDir = $context->getSourceDirectory();
        $version = $context->getVersion();
        $fs = $this->os->getFilesystem();
        $rules = $fs->readFile("{$rootDir}/config/default.rules");
        // This option has been introduced in 0.8.0 and removed in 0.14.0
        if (version_compare($version, '0.8.0') >= 0 && version_compare($version, '0.14.0') < 0) {
            $rules .= "\n# Disable \"PHP version is not officially maintained anymore\" message\nsp.global.show_old_php_warning.disable();\n";
        }
        // Before 0.12.0 the rules use the parameter names of PHP 7, which PHP 8 renamed: the rules wouldn't match
        if (version_compare($version, '0.12.0') < 0 && $this->php->getMajorMinorVersion() >= 800) {
            $rules = strtr($rules, [
                'function("chmod").param("mode")' => 'function("chmod").param("permissions")',
                'function("function_exists").param("function_name")' => 'function("function_exists").param("function")',
                'function("ini_get").param("varname")' => 'function("ini_get").param("option")',
                'function("ini_set").param("varname")' => 'function("ini_set").param("option")',
                'function("is_callable").param("var")' => 'function("is_callable").param("value")',
                'function("mail").param("additional_parameters")' => 'function("mail").param("additional_params")',
                'function("move_uploaded_file").param("destination")' => 'function("move_uploaded_file").param("to")',
                'function("move_uploaded_file").param("new_path")' => 'function("move_uploaded_file").param("to")',
                'function("putenv").param("setting")' => 'function("putenv").param("assignment")',
            ]);
        }
        $ipeRoot = self::getCLIRootDir();
        if ($ipeRoot !== '' && $context->getOptionValues()->hasCustomValue(self::OPTION_ALLOW_IPE)) {
            // The first matching rule wins
            $rules = self::buildIPEExceptions($rules, $ipeRoot) . $rules;
        }
        $fs->writeFile($this->getRulesFile(), $rules);

        return "{$rootDir}/src";
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\PatchesSourceCode::patchSourceCode()
     */
    public function patchSourceCode(Extension\BuildContext $context)
    {
        if ($this->php->getMajorMinorVersion() >= 703) {
            return;
        }
        $fs = $this->os->getFilesystem();
        $file = "{$context->getSourceDirectory()}/sp_php_compat.h";
        if (!$fs->isFile($file)) {
            return;
        }
        // Some builds of PHP before 7.3 (like the ones of sury) already provide zend_string_efree()
        $definition = 'static zend_always_inline void zend_string_efree(';
        $code = $fs->readFile($file);
        if (strpos($code, $definition) !== false && strpos($code, '#define zend_string_efree ') === false) {
            $fs->writeFile($file, str_replace($definition, "#define zend_string_efree ipe_zend_string_efree\n{$definition}", $code));
        }
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\ProvidesConfigureArguments::getConfigureArguments()
     */
    public function getConfigureArguments(Extension\BuildContext $context)
    {
        return ['--enable-snuffleupagus'];
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\ProvidesIniSettings::getIniSettings()
     */
    public function getIniSettings()
    {
        return "sp.configuration_file={$this->getRulesFile()}\n";
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\GitHubExtension::getGitHubRepository()
     */
    protected function getGitHubRepository()
    {
        return 'jvoisin/snuffleupagus';
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\GitHubExtension::getGitReference()
     */
    protected function getGitReference($version)
    {
        return "v{$version}";
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\GitHubExtension::getLatestGitHubVersion()
     */
    protected function getLatestGitHubVersion()
    {
        $phpVersion = $this->php->getMajorMinorVersion();
        if ($phpVersion <= 800) {
            return '0.9.0';
        }

        return $phpVersion <= 801 ? '0.10.0' : self::VERSION;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\GitHubExtension::getSourceDependencies()
     */
    protected function getSourceDependencies($version)
    {
        // With PHP 7 configure needs libpcre (it defines HAVE_PCRE)
        return $this->php->getMajorMinorVersion() < 800 ? [SystemDependencies\libpcre::HANDLE] : [];
    }

    /**
     * When IPE is used as a library, the projects using it handle the rules.
     *
     * @return string empty string if IPE is not running as a program
     */
    private static function getCLIRootDir()
    {
        return defined('IPE_CLI_ROOT_DIR') ? IPE_CLI_ROOT_DIR : '';
    }

    /**
     * snuffleupagus ignores the function_r() rules for the functions that have function() rules, so we need an exception for every function.
     *
     * @param string $rules
     * @param non-empty-string $ipeRoot the directory containing the IPE files (it may start with phar://)
     *
     * @return string
     */
    private static function buildIPEExceptions($rules, $ipeRoot)
    {
        $functions = [];
        if (preg_match_all('/^[^#\r\n]*\.function\("([^"]+)"\)/m', $rules, $matches)) {
            foreach ($matches[1] as $chain) {
                foreach (explode('>', $chain) as $function) {
                    if (!in_array($function, self::$functionsNotUsedByIPE, true)) {
                        $functions[$function] = true;
                    }
                }
            }
        }
        if ($functions === []) {
            return '';
        }
        ksort($functions);
        if (strpos($ipeRoot, 'phar://') === 0) {
            $ipeRoot = substr($ipeRoot, strlen('phar://'));
        }
        $paths = [$ipeRoot];
        $realPath = realpath($ipeRoot);
        if ($realPath !== false && $realPath !== $ipeRoot) {
            $paths[] = $realPath;
        }
        // snuffleupagus removes a backslash before every character
        $regex = addcslashes('^(phar://)?(' . implode('|', array_map('preg_quote', $paths)) . ')(/|$)', '\\"');
        $result = "# BEGIN install-php-extensions rules (--snuffleupagus:allow-ipe)\n";
        foreach (array_keys($functions) as $function) {
            $result .= "sp.disable_function.function(\"{$function}\").filename_r(\"{$regex}\").allow();\n";
        }

        return "{$result}# END install-php-extensions rules\n\n";
    }

    /**
     * @return non-empty-string
     */
    private function getRulesFile()
    {
        return "{$this->php->getIniScanDir()}/snuffleupagus.rules";
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Extension\DeclaresThreadSafetySupport::supportsZTS()
     */
    public function supportsZTS()
    {
        // The default versions for PHP 8.1 and earlier are older than 0.15.0
        return $this->php->getMajorMinorVersion() >= 802;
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
}
