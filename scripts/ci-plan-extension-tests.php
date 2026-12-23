<?php

declare(strict_types=1);

/*
 * Plan the extension tests.
 * Syntax:
 * - php scripts/ci-plan-extension-tests.php <base commit> <head commit>
 *   For pull requests (see CONTRIBUTING.md)
 * - php scripts/ci-plan-extension-tests.php --quick [<commit before> <commit after>]
 *   For pushes and manual runs: install one extension in a few Docker images (if the commits are specified, only if relevant files changed)
 * - php scripts/ci-plan-extension-tests.php --monitor <PHP version>
 *   Install the extensions that support one of the two previous PHP versions, but not the specified one (ignoring the supported PHP versions), to find out when they start supporting it
 * Writes to the file specified by the GITHUB_OUTPUT environment variable (if set):
 * - jobs: the JSON array of the jobs, each one with the operating system of the test environments, the group of the tests, the PHP version (empty string for all), the architecture, and the GitHub Actions runner (empty if there's nothing to test)
 * - tests: the JSON array of the tests, each one with the space-separated extensions, the PHP version, whether PHP is thread-safe, the options of install-php-extensions (if any), the group (if not the default one), and the requested architectures (if any)
 */

namespace IPE\Scripts\CI\PlanExtensionTests;

use IPE\Architecture;
use IPE\CLI\Argv;
use IPE\Dev\DockerImage;
use IPE\Dev\DockerImages;
use IPE\Dev\ExtensionFactory;
use IPE\Dev\Git;
use IPE\Dev\HomebrewFormula;
use IPE\Dev\SlowExtensions;
use IPE\Dev\TestEnvironment;
use IPE\Dev\TestEnvironments;
use IPE\Dev\UninstallableExtensions;
use IPE\Extension;

set_error_handler(
    static function (int $errno, string $errstr, string $errfile = '', int $errline = 0): never {
        throw new \RuntimeException("Error {$errno}: {$errstr}" . ($errfile === '' ? '' : " in {$errfile}" . ($errline === 0 ? '' : " at line {$errline}")));
    },
    -1,
);

define('IPE_CLI_ROOT_DIR', dirname(__DIR__));

require_once IPE_CLI_ROOT_DIR . '/src/autoload.php';

/**
 * When one of these files changes, at least one extension must be tested.
 */
const PATHS_REQUIRING_TESTS_REGEX = [
    // The contents of the PHAR files
    '{^bin/install-php-extensions$}',
    '{^src/(?!Dev/).+\.php$}',
    '{^composer\.(?:json|lock)$}',
    // How the PHAR files are built
    '{^bin/build-phar$}',
    // How the extensions are tested
    '{^scripts/ci-(?:plan|run)-extension-tests\.php$}',
    '{^\.github/workflows/tests\.yml$}',
    '{^test/extensions/_bootstrap\.php$}',
    '{^src/Dev/(?:DockerImages?|HomebrewFormula|SlowExtensions|TestEnvironments?|UninstallableExtensions)\.php$}',
];

/**
 * A bundled extension without system dependencies, so that the quick test is fast.
 */
const QUICK_TEST_EXTENSION = 'calendar';

const QUICK_TEST_PHP_VERSION = '8.5';

const MAX_JOBS_PER_MATRIX = 256;

/**
 * The architectures of the machines where the tests can be run.
 */
const ARCHITECTURES = [Architecture::X64, Architecture::ARM64];

/**
 * The extensions that don't support a PHP version are installed with this option to find out when they start supporting it.
 */
const MONITOR_OPTIONS = ['--unsupported-extensions=force'];

/**
 * The names that can be used in the Test-Distro lines for a whole family of distros.
 */
const DISTRO_FAMILIES = [
    'rhellike' => ['almalinux*', 'amazonlinux*', 'fedora*'],
];

/**
 * When the test environments of an operating system install every extension more than these times, its job is split by PHP version (GitHub Actions stops the jobs after 6 hours).
 */
const MAX_INSTALLATIONS_PER_EXTENSION = 8;

/**
 * The extensions to be tested more times, each time with different install-php-extensions options (an empty list means the default options).
 */
const OPTION_VARIANTS = [
    'saxon' => [
        [],
        ['--saxon:edition=EE'],
        ['--saxon:edition=PE'],
        ['--saxon:edition=HE'],
    ],
];

/**
 * A mistake in the commit messages: only its message is shown.
 */
final class InvalidRequestException extends \RuntimeException
{
}

final class RequestedTest
{
    /**
     * @param non-empty-list<non-empty-string> $extensions
     * @param list<non-empty-string>|null $phpVersions NULL for all the PHP versions
     * @param non-empty-list<string>|null $operatingSystems NULL for all the operating systems
     * @param non-empty-list<string>|null $architectures NULL for the default architecture of every test environment
     */
    public function __construct(
        public readonly array $extensions,
        public readonly ?array $phpVersions,
        public readonly ?array $operatingSystems,
        public readonly ?array $architectures,
        public readonly string $source,
    ) {
    }

    /**
     * Sorted, so that a+b and b+a are the same test.
     */
    public function getKey(): string
    {
        $extensions = $this->extensions;
        sort($extensions, SORT_STRING);

        return implode(' ', $extensions);
    }
}

/**
 * @param list<string> $arguments
 *
 * @throws \RuntimeException
 *
 * @return list<string> the lines of the standard output
 */
function git(array $arguments): array
{
    $result = Git::run($arguments);
    if ($result === null) {
        throw new \RuntimeException('git is not available');
    }
    [$rc, $output, $error] = $result;
    if ($rc !== 0) {
        throw new \RuntimeException('git ' . implode(' ', $arguments) . " failed (exit code: {$rc}):\n" . trim($error));
    }
    $output = rtrim(str_replace("\r\n", "\n", $output), "\n");

    return $output === '' ? [] : explode("\n", $output);
}

/**
 * @throws \RuntimeException
 *
 * @return list<string> the lines of the message (including the subject)
 */
function getCommitMessage(string $hash): array
{
    return git(['log', '-n', '1', '--format=%B', $hash]);
}

/**
 * @return list<non-empty-string>
 */
function splitList(string $list): array
{
    return array_values(array_filter(preg_split('/[\s,;]+/', $list) ?: [], static fn (string $item): bool => $item !== ''));
}

/**
 * @param non-empty-string $pattern an operating system, a pattern with "*" wildcards, or a key of DISTRO_FAMILIES
 *
 * @throws InvalidRequestException
 *
 * @return non-empty-list<string>
 */
function resolveOperatingSystems(string $pattern): array
{
    $family = DISTRO_FAMILIES[strtolower($pattern)] ?? null;
    if ($family !== null) {
        return array_merge(...array_map(resolveOperatingSystems(...), $family));
    }
    $regex = '/^' . str_replace('\*', '.*', preg_quote($pattern, '/')) . '$/Di';
    $result = array_values(array_filter(TestEnvironments::getOperatingSystems(), static fn (string $os): bool => preg_match($regex, $os) === 1));
    if ($result === []) {
        throw new InvalidRequestException(<<<EOT
            Test-Distro: {$pattern} doesn't match any distro.
            See the available distros at https://github.com/mlocati/install-php-extensions/blob/main/CONTRIBUTING.md#available-distros
            EOT);
    }

    return $result;
}

/**
 * @param non-empty-string $name an architecture, or "all"
 *
 * @throws InvalidRequestException
 *
 * @return non-empty-list<string>
 */
function resolveArchitectures(string $name): array
{
    $name = strtolower($name);
    if ($name === 'all') {
        return ARCHITECTURES;
    }
    if (!in_array($name, ARCHITECTURES, true)) {
        throw new InvalidRequestException("Test-Arch: {$name} is not valid: use " . implode(', ', ARCHITECTURES) . ' or all.');
    }

    return [$name];
}

/**
 * The handle of the supported extension (if any) whose files include a path.
 *
 * @param array<string, class-string<Extension>> $extensionClasses
 *
 * @return non-empty-string|null
 */
function getChangedExtensionHandle(string $path, array $extensionClasses): ?string
{
    if (!preg_match('_^(?:src/Extensions|test/extensions)/(?<className>[^/]+)(?:\.php$|/)_', $path, $matches)) {
        return null;
    }
    $class = array_find($extensionClasses, static fn (string $class): bool => new \ReflectionClass($class)->getShortName() === $matches['className']);

    return $class === null ? null : $class::getHandle();
}

/**
 * The supported extensions whose files have been changed by a commit.
 *
 * @param array<string, class-string<Extension>> $extensionClasses
 *
 * @throws \RuntimeException
 *
 * @return list<non-empty-string> sorted
 */
function getExtensionsChangedByCommit(string $hash, array $extensionClasses): array
{
    $handles = [];
    foreach (git(['diff-tree', '--no-commit-id', '--name-only', '--no-renames', '-r', $hash]) as $path) {
        $handle = getChangedExtensionHandle($path, $extensionClasses);
        if ($handle !== null) {
            $handles[$handle] = true;
        }
    }
    $handles = array_keys($handles);
    sort($handles, SORT_STRING);

    return $handles;
}

/**
 * Inspect the commits starting from the most recent one, until a "-STOP-" is found.
 * The Test-PHP, Test-Distro and Test-Arch lines apply also to the extensions whose files have been changed by the same commit.
 *
 * @param array<string, class-string<Extension>> $extensionClasses
 *
 * @throws \RuntimeException
 *
 * @return array{list<RequestedTest>, bool} the requested tests, and whether "-STOP-" has been found
 */
function collectTestsFromCommits(string $base, string $head, array $extensionClasses): array
{
    echo "### Commits of the pull request (from the most recent)\n";
    $result = [];
    foreach (git(['rev-list', "{$base}..{$head}"]) as $hash) {
        $shortHash = substr($hash, 0, 7);
        $message = getCommitMessage($hash);
        echo "- {$shortHash} ", $message[0] ?? '', "\n";
        $tests = [];
        $phpVersions = null;
        $operatingSystems = null;
        $architectures = null;
        $stop = false;
        foreach ($message as $line) {
            if (preg_match('/^\s*Test-PHP:(.*)$/i', $line, $matches)) {
                echo '  ', trim($line), "\n";
                $phpVersions = array_merge($phpVersions ?? [], splitList($matches[1]));
                continue;
            }
            if (preg_match('/^\s*Test-Distro:(.*)$/i', $line, $matches)) {
                echo '  ', trim($line), "\n";
                foreach (splitList($matches[1]) as $pattern) {
                    $operatingSystems = array_merge($operatingSystems ?? [], resolveOperatingSystems($pattern));
                }
                continue;
            }
            if (preg_match('/^\s*Test-Arch:(.*)$/i', $line, $matches)) {
                echo '  ', trim($line), "\n";
                foreach (splitList($matches[1]) as $name) {
                    $architectures = array_merge($architectures ?? [], resolveArchitectures($name));
                }
                continue;
            }
            if ($stop || !preg_match('/^\s*Test:(.*)$/i', $line, $matches)) {
                continue;
            }
            echo '  ', trim($line), "\n";
            foreach (splitList($matches[1]) as $item) {
                if ($item === '-STOP-') {
                    // Keep reading the message: Test-PHP, Test-Distro and Test-Arch may follow
                    $stop = true;
                    break;
                }
                $extensions = array_values(array_filter(explode('+', $item), static fn (string $extension): bool => $extension !== ''));
                if ($extensions !== []) {
                    $tests[] = $extensions;
                }
            }
        }
        if (!$stop && ($phpVersions !== null || $operatingSystems !== null || $architectures !== null)) {
            foreach (getExtensionsChangedByCommit($hash, $extensionClasses) as $handle) {
                echo "  {$handle}: changed by this commit\n";
                $tests[] = [$handle];
            }
        }
        foreach ($tests as $extensions) {
            $result[] = new RequestedTest(
                $extensions,
                $phpVersions === null ? null : array_values(array_unique($phpVersions)),
                $operatingSystems === null ? null : array_values(array_unique($operatingSystems)),
                $architectures === null ? null : array_values(array_unique($architectures)),
                "commit {$shortHash}",
            );
        }
        if ($stop) {
            echo "  -STOP- found: the older commits are not inspected, and the extensions whose files have been changed are not tested automatically\n";

            return [$result, true];
        }
    }
    if ($result === []) {
        echo "No extensions requested in the commit messages\n";
    }

    return [$result, false];
}

/**
 * @param list<string> $changedFiles
 * @param array<string, class-string<Extension>> $extensionClasses
 *
 * @return list<RequestedTest>
 */
function collectTestsFromChanges(array $changedFiles, array $extensionClasses): array
{
    echo "### Changed files of the supported extensions\n";
    $handles = [];
    foreach ($changedFiles as $path) {
        $handle = getChangedExtensionHandle($path, $extensionClasses);
        if ($handle !== null) {
            echo "- {$path} ({$handle})\n";
            $handles[$handle] = true;
        }
    }
    if ($handles === []) {
        echo "(none)\n";
    }
    $handles = array_keys($handles);
    sort($handles, SORT_STRING);

    return array_map(static fn (string $handle): RequestedTest => new RequestedTest([$handle], null, null, null, 'changed files'), $handles);
}

/**
 * @param list<string> $changedFiles
 *
 * @return list<string>
 */
function getFilesRequiringTests(array $changedFiles): array
{
    return array_values(array_filter($changedFiles, static fn (string $path): bool => array_any(PATHS_REQUIRING_TESTS_REGEX, static fn (string $regex): bool => preg_match($regex, $path) === 1)));
}

/**
 * @param array{string, string}|null $commits the commits before and after a push
 *
 * @throws \RuntimeException
 */
function isQuickTestNeeded(?array $commits): bool
{
    echo "### Quick test\n";
    if ($commits === null) {
        echo "No commits specified: the quick test is needed\n";

        return true;
    }
    [$before, $after] = $commits;
    // The commit before the push is all zeroes for new branches, and it may be missing after a force push
    $result = preg_match('/^0+$/D', $before) === 1 ? null : Git::run(['cat-file', '-e', "{$before}^{commit}"]);
    if ($result === null || $result[0] !== 0) {
        echo "The commit {$before} is not available: the quick test is needed\n";

        return true;
    }
    $filesRequiringTests = getFilesRequiringTests(git(['diff', '--name-only', '--no-renames', $before, $after]));
    if ($filesRequiringTests === []) {
        echo "No changed files affect install-php-extensions or its tests: the quick test is not needed\n";

        return false;
    }
    echo "These files affect install-php-extensions or its tests:\n- " . implode("\n- ", $filesRequiringTests) . "\n";

    return true;
}

/**
 * The most recent Alpine and Debian of the official Docker PHP images (not macOS: its runners are often not available).
 *
 * @return list<string>
 */
function getQuickTestOperatingSystems(): array
{
    $officialImages = array_filter(DockerImages::getAll(), static fn (DockerImage $image): bool => $image->getBaseImage() === '');
    $all = array_values(array_unique(array_map(static fn (DockerImage $image): string => $image->getOS(), $officialImages)));
    $alpine = array_values(array_filter($all, static fn (string $os): bool => str_starts_with($os, 'alpine')));
    $debian = array_values(array_diff($all, $alpine));

    return [$alpine[count($alpine) - 1], $debian[count($debian) - 1]];
}

/**
 * The extensions that support one of the two PHP versions before $phpVersion, but not $phpVersion, to be tested on the most recent Debian of the official Docker PHP images.
 *
 * @param array<string, class-string<Extension>> $extensionClasses
 * @param list<string> $allPHPVersions sorted from the most recent
 *
 * @throws InvalidRequestException
 *
 * @return list<array{extensions: string, options: list<string>, php: string, zts: bool, group: string, os: non-empty-list<string>, arch: non-empty-list<string>|null}>
 */
function planMonitorTests(string $phpVersion, array $extensionClasses, array $allPHPVersions): array
{
    $previousPHPVersions = array_slice(array_values(array_filter($allPHPVersions, static fn (string $version): bool => version_compare($version, $phpVersion) < 0)), 0, 2);
    $officialImages = array_filter(DockerImages::getAll(), static fn (DockerImage $image): bool => $image->getBaseImage() === '' && $image->getPHPVersion() === $phpVersion && !str_starts_with($image->getOS(), 'alpine'));
    if ($previousPHPVersions === [] || $officialImages === []) {
        throw new InvalidRequestException("Unable to monitor PHP {$phpVersion}: no previous PHP versions, or no official Debian Docker images");
    }
    $os = array_values($officialImages)[count($officialImages) - 1]->getOS();
    echo '### Extensions that support PHP ', implode(' or ', $previousPHPVersions), " but not PHP {$phpVersion} (to be tested on {$os})\n";
    $result = [];
    foreach ($extensionClasses as $handle => $class) {
        $supported = $class::getSupportedPHPVersions();
        if (in_array($phpVersion, $supported, true) || array_intersect($previousPHPVersions, $supported) === []) {
            continue;
        }
        if (requiresCredentials($class)) {
            echo "- {$handle}: skipped (it requires credentials)\n";
            continue;
        }
        $zts = array_find([false, true], static fn (bool $zts): bool => supportsThreadSafety($class, $phpVersion, $zts) && array_any(DockerImages::find($phpVersion, $zts), static fn (DockerImage $image): bool => $image->getOS() === $os));
        if ($zts === null) {
            echo "- {$handle}: skipped (no Docker image)\n";
            continue;
        }
        $group = getTestGroup([$class]);
        echo "- {$handle}", $zts ? ' (ZTS)' : '', $group === '' ? '' : ' (in its own job)', "\n";
        $result[] = ['extensions' => $handle, 'options' => MONITOR_OPTIONS, 'php' => $phpVersion, 'zts' => $zts, 'group' => $group, 'os' => [$os], 'arch' => null];
    }
    if ($result === []) {
        echo "(none)\n";
    }

    return $result;
}

/**
 * The class of the supported extension (if any) of an argument like "xdebug", "xdebug:^3.3", "xdebug/xdebug" or "php/imap".
 *
 * @param array<string, class-string<Extension>> $extensionClasses
 *
 * @return class-string<Extension>|null
 */
function getExtensionClass(string $argument, array $extensionClasses): ?string
{
    $name = explode(':', $argument, 2)[0];
    if (!str_contains($name, '/')) {
        return $extensionClasses[$name] ?? null;
    }

    return array_find($extensionClasses, static fn (string $class): bool => array_any(Extension\Registry::getComposerPackageNames($class), static fn (string $composerName): bool => strcasecmp($composerName, $name) === 0));
}

/**
 * The tests with slow extensions are grouped by those extensions, so that they are run in their own jobs (the other tests end sooner, and no job exceeds the GitHub time limit); the other tests are in the default group (an empty string).
 *
 * @param list<class-string<Extension>> $classes
 */
function getTestGroup(array $classes): string
{
    $slowHandles = array_values(array_intersect(SlowExtensions::getHandles(), array_map(static fn (string $class): string => $class::getHandle(), $classes)));

    return implode('+', $slowHandles);
}

/**
 * The CI has no credentials for the vendors.
 *
 * @param class-string<Extension> $class
 */
function requiresCredentials(string $class): bool
{
    return is_subclass_of($class, Extension\RequiresBinaryArchiveCredentials::class);
}

/**
 * @param class-string<Extension> $class
 */
function supportsThreadSafety(string $class, string $phpVersion, bool $zts): bool
{
    if (!is_subclass_of($class, Extension\DeclaresThreadSafetySupport::class)) {
        return true;
    }
    $extension = ExtensionFactory::createForPHPVersion($class, $phpVersion);

    return $zts ? $extension->supportsZTS() : $extension->supportsNTS();
}

/**
 * The combinations of the option variants of the extensions.
 *
 * @param list<class-string<Extension>> $classes
 *
 * @return non-empty-list<list<string>>
 */
function getOptionVariants(array $classes): array
{
    $result = [[]];
    foreach ($classes as $class) {
        $variants = OPTION_VARIANTS[$class::getHandle()] ?? [[]];
        $combinations = [];
        foreach ($result as $options) {
            foreach ($variants as $variant) {
                $combinations[] = array_merge($options, $variant);
            }
        }
        $result = $combinations;
    }

    return $result;
}

/**
 * @param array<string, class-string<Extension>> $extensionClasses
 * @param list<string> $allPHPVersions sorted from the most recent
 * @param list<string> $operatingSystems
 *
 * @return list<array{extensions: string, options: list<string>, php: string, zts: bool, group: string, os: non-empty-list<string>, arch: non-empty-list<string>|null}> os: the operating systems of the test environments to be used, arch: the requested architectures (NULL for the default one of the environments)
 */
function planTest(RequestedTest $test, array $extensionClasses, array $allPHPVersions, array $operatingSystems): array
{
    if ($test->phpVersions === null) {
        $phpVersions = $allPHPVersions;
    } else {
        echo '  - Requested PHP versions: ',implode(', ', $test->phpVersions), "\n";
        $phpVersions = array_values(array_intersect($allPHPVersions, $test->phpVersions));
    }
    if ($test->operatingSystems !== null) {
        echo '  - Requested distros: ', implode(', ', $test->operatingSystems), "\n";
        $operatingSystems = array_values(array_intersect($operatingSystems, $test->operatingSystems));
    }
    $architectures = $test->architectures;
    if ($architectures !== null) {
        echo '  - Requested architectures: ', implode(', ', $architectures), "\n";
    }
    $classes = [];
    foreach ($test->extensions as $extension) {
        $class = getExtensionClass($extension, $extensionClasses);
        if ($class === null) {
            echo "  - {$extension} is not supported by IPE: it may work with any PHP version\n";
        } else {
            echo "  - {$extension} supports PHP ", implode(', ', $class::getSupportedPHPVersions()), "\n";
            if (requiresCredentials($class)) {
                echo "  => skipped: {$extension} requires credentials\n";

                return [];
            }
            $classes[] = $class;
            $phpVersions = array_values(array_intersect($phpVersions, $class::getSupportedPHPVersions()));
        }
    }
    $uninstallableOperatingSystems = array_values(array_filter($operatingSystems, static fn (string $os): bool => array_any($classes, static fn (string $class): bool => UninstallableExtensions::isUninstallable($class::getHandle(), $os))));
    if ($uninstallableOperatingSystems !== []) {
        echo '  - Not installable on (skipped): ', implode(', ', $uninstallableOperatingSystems), "\n";
        $operatingSystems = array_values(array_diff($operatingSystems, $uninstallableOperatingSystems));
    }
    $group = getTestGroup($classes);
    if ($group !== '') {
        echo "  - Tested in the jobs of {$group}\n";
    }
    $optionVariants = getOptionVariants($classes);
    if (count($optionVariants) > 1) {
        echo "  - Tested with these options:\n";
        foreach ($optionVariants as $options) {
            echo '     - ', $options === [] ? '(default)' : implode(' ', $options), "\n";
        }
    }
    $result = [];
    foreach ($phpVersions as $phpVersion) {
        $supportedZTS = array_values(array_filter([false, true], static fn (bool $zts): bool => array_all($classes, static fn (string $class): bool => supportsThreadSafety($class, $phpVersion, $zts))));
        if ($supportedZTS === []) {
            echo "  - PHP {$phpVersion}: skipped (no build of PHP supports all the extensions)\n";
            continue;
        }
        // Use the ZTS environment of an operating system only if there's no NTS one (since PHP 8.6 the official Docker images are ZTS)
        $coveredOperatingSystems = [];
        foreach ($supportedZTS as $zts) {
            $environmentOperatingSystems = array_values(array_diff(array_intersect(array_map(static fn (TestEnvironment $environment): string => $environment->getOS(), array_filter(TestEnvironments::find($phpVersion, $zts), static fn (TestEnvironment $environment): bool => TestEnvironments::getArchitecturesToTest($environment, $architectures) !== [])), $operatingSystems), $coveredOperatingSystems));
            if ($environmentOperatingSystems === []) {
                continue;
            }
            $coveredOperatingSystems = array_merge($coveredOperatingSystems, $environmentOperatingSystems);
            foreach ($optionVariants as $options) {
                $result[] = ['extensions' => implode(' ', $test->extensions), 'options' => $options, 'php' => $phpVersion, 'zts' => $zts, 'group' => $group, 'os' => $environmentOperatingSystems, 'arch' => $architectures];
            }
        }
        if ($coveredOperatingSystems === []) {
            echo "  - PHP {$phpVersion}: skipped (no test environment)\n";
        }
    }
    if ($result === []) {
        echo "  => no PHP version to be tested\n";
    } else {
        echo "  => to be tested on:\n";
        foreach ($result as $item) {
            echo "     - PHP {$item['php']}" . ($item['zts'] ? ' (ZTS)' : '') . ($item['options'] === [] ? '' : ' with ' . implode(' ', $item['options'])) . ': ' . implode(', ', $item['os']) . "\n";
        }
    }

    return $result;
}

/**
 * The operating systems whose test environments install every extension more than MAX_INSTALLATIONS_PER_EXTENSION times, and macOS (so that every job installs only one PHP formula).
 *
 * @return list<string>
 */
function getOperatingSystemsToSplit(): array
{
    $installations = [];
    foreach (TestEnvironments::getAll() as $environment) {
        $installations[$environment->getOS()][$environment->getPHPVersion()] = $environment->getInstallationsPerExtension();
    }
    $result = array_keys(array_filter($installations, static fn (array $perPHPVersion): bool => array_sum($perPHPVersion) > MAX_INSTALLATIONS_PER_EXTENSION));

    return array_values(array_unique(array_merge($result, [HomebrewFormula::OS])));
}

/**
 * @return array<string, array<string, non-empty-string>> the keys are the operating systems and the architectures, the values are the GitHub Actions runners of their test environments
 */
function getRunners(): array
{
    $result = [];
    foreach (TestEnvironments::getAll() as $environment) {
        foreach ($environment->getArchitectures() as $architecture) {
            $result[$environment->getOS()][$architecture] = $environment->getRunsOn($architecture);
        }
    }

    return $result;
}

/**
 * @param list<string>|null $requested the architectures requested for the tests (NULL for the default one of every environment)
 *
 * @return list<string> the architectures where the tests are run in the test environments of an operating system for a PHP version
 */
function getEnvironmentArchitectures(string $os, string $phpVersion, bool $zts, ?array $requested): array
{
    $result = [];
    foreach (TestEnvironments::find($phpVersion, $zts) as $environment) {
        if ($environment->getOS() === $os) {
            $result = array_merge($result, TestEnvironments::getArchitecturesToTest($environment, $requested));
        }
    }

    return array_values(array_unique($result));
}

/**
 * One job for every operating system and architecture used by every group of tests.
 * The default group is split by PHP version on the operating systems returned by getOperatingSystemsToSplit() (the other groups test one slow extension each).
 * A job is created only for the architectures supported by the test environments of its tests.
 *
 * @param list<array{php: string, zts: bool, group: string, os: non-empty-list<string>, arch: non-empty-list<string>|null}> $tests
 * @param list<string> $operatingSystems
 *
 * @return list<array{distro: string, group: string, php: string, arch: string, runs-on: non-empty-string}>
 */
function getJobs(array $tests, array $operatingSystems): array
{
    $usedOperatingSystems = [];
    $phpVersions = [];
    // group => operating system => PHP version ('' for all) => architectures
    $supportedArchitectures = [];
    foreach ($tests as $test) {
        $group = $test['group'];
        $usedOperatingSystems[$group] = array_merge($usedOperatingSystems[$group] ?? [], $test['os']);
        foreach ($test['os'] as $os) {
            $testArchitectures = getEnvironmentArchitectures($os, $test['php'], $test['zts'], $test['arch']);
            foreach (['', $test['php']] as $phpKey) {
                $supportedArchitectures[$group][$os][$phpKey] = array_merge($supportedArchitectures[$group][$os][$phpKey] ?? [], $testArchitectures);
            }
            if ($group === '') {
                $phpVersions[$os][] = $test['php'];
            }
        }
    }
    ksort($usedOperatingSystems, SORT_STRING);
    $operatingSystemsToSplit = getOperatingSystemsToSplit();
    $runners = getRunners();
    $result = [];
    $addJobs = static function (string $os, string $group, string $phpVersion) use (&$result, $runners, $supportedArchitectures): void {
        foreach (ARCHITECTURES as $architecture) {
            if (in_array($architecture, $supportedArchitectures[$group][$os][$phpVersion], true)) {
                $result[] = ['distro' => $os, 'group' => $group, 'php' => $phpVersion, 'arch' => $architecture, 'runs-on' => $runners[$os][$architecture]];
            }
        }
    };
    foreach ($usedOperatingSystems as $group => $groupOperatingSystems) {
        foreach (array_intersect($operatingSystems, $groupOperatingSystems) as $os) {
            if ($group !== '' || !in_array($os, $operatingSystemsToSplit, true)) {
                $addJobs($os, $group, '');
                continue;
            }
            $osPHPVersions = array_values(array_unique($phpVersions[$os]));
            usort($osPHPVersions, static fn (string $a, string $b): int => version_compare($a, $b));
            foreach ($osPHPVersions as $phpVersion) {
                $addJobs($os, $group, $phpVersion);
            }
        }
    }

    return $result;
}

/**
 * @throws \JsonException
 * @throws \RuntimeException
 */
function writeOutput(string $name, mixed $value): void
{
    $line = "{$name}=" . json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
    $outputFile = getenv('GITHUB_OUTPUT');
    if (!is_string($outputFile) || $outputFile === '') {
        echo $line;
    } elseif (file_put_contents($outputFile, $line, FILE_APPEND) === false) {
        throw new \RuntimeException("Failed to write to {$outputFile}");
    }
}

/**
 * @param array<string, class-string<Extension>> $extensionClasses
 *
 * @throws \RuntimeException
 *
 * @return list<RequestedTest>|null NULL if the pull request must specify the extensions to be tested
 */
function collectTestsForPullRequest(string $base, string $head, array $extensionClasses): ?array
{
    $changedFiles = git(['diff', '--name-only', '--no-renames', "{$base}...{$head}"]);
    [$requestedTests, $stopFound] = collectTestsFromCommits($base, $head, $extensionClasses);
    if ($stopFound) {
        return $requestedTests;
    }
    $requestedTests = array_merge($requestedTests, collectTestsFromChanges($changedFiles, $extensionClasses));
    $filesRequiringTests = getFilesRequiringTests($changedFiles);
    // "Test: -STOP-" explicitly asks for no tests
    if ($requestedTests === [] && $filesRequiringTests !== []) {
        fwrite(STDERR, "These files affect install-php-extensions or its tests:\n- " . implode("\n- ", $filesRequiringTests) . "\n" . <<<'EOT'
            but no extension is going to be tested.
            Please specify at least one extension to be tested, for example by adding

            Test: zip

            to a commit of your pull request.

            See https://github.com/mlocati/install-php-extensions/blob/main/CONTRIBUTING.md#testing-extensions-in-pull-requests

            EOT);

        return null;
    }

    return $requestedTests;
}

/**
 * @param non-empty-list<string> $argv
 */
function main(array $argv): int
{
    $arguments = array_slice($argv, 1);
    $quick = ($arguments[0] ?? '') === '--quick';
    $monitor = ($arguments[0] ?? '') === '--monitor';
    if ($quick || $monitor) {
        array_shift($arguments);
    }
    $commits = !$monitor && count($arguments) === 2 && !in_array('', $arguments, true) ? [$arguments[0], $arguments[1]] : null;
    $monitorPHPVersion = $monitor && count($arguments) === 1 && preg_match('/^\d+\.\d+$/D', $arguments[0]) ? $arguments[0] : '';
    if ($commits === null && !($quick && $arguments === []) && $monitorPHPVersion === '') {
        fwrite(STDERR, "Syntax:\n- {$argv[0]} <base commit> <head commit>\n- {$argv[0]} --quick [<commit before> <commit after>]\n- {$argv[0]} --monitor <PHP version>\n");

        return 1;
    }
    try {
        $extensionClasses = [];
        foreach (\IPE\createApp()->make(Extension\Registry::class)->getExtensionClasses() as $class) {
            $extensionClasses[$class::getHandle()] = $class;
        }
        $allPHPVersions = array_values(array_unique(array_merge(...array_map(static fn (string $class): array => $class::getSupportedPHPVersions(), array_values($extensionClasses)))));
        usort($allPHPVersions, static fn (string $a, string $b): int => version_compare($b, $a));
        $tests = [];
        if ($monitorPHPVersion !== '') {
            $tests = planMonitorTests($monitorPHPVersion, $extensionClasses, $allPHPVersions);
            $requestedTests = [];
            $operatingSystems = TestEnvironments::getOperatingSystems();
        } elseif ($commits !== null && !$quick) {
            $requestedTests = collectTestsForPullRequest($commits[0], $commits[1], $extensionClasses);
            if ($requestedTests === null) {
                return 1;
            }
            $operatingSystems = TestEnvironments::getOperatingSystems();
        } else {
            $requestedTests = isQuickTestNeeded($commits) ? [new RequestedTest([QUICK_TEST_EXTENSION], [QUICK_TEST_PHP_VERSION], null, null, 'quick test')] : [];
            $operatingSystems = getQuickTestOperatingSystems();
        }
        $planned = [];
        foreach ($requestedTests as $requestedTest) {
            $key = $requestedTest->getKey();
            // The most recent commits take precedence
            if (isset($planned[$key])) {
                echo "### {$key} (from {$requestedTest->source}): ignored, already requested by {$planned[$key]}\n";
                continue;
            }
            $planned[$key] = $requestedTest->source;
            echo "### {$key} (from {$requestedTest->source})\n";
            $tests = array_merge($tests, planTest($requestedTest, $extensionClasses, $allPHPVersions, $operatingSystems));
        }
        if ($tests === []) {
            echo "No extensions to be tested\n";
        }
        usort($tests, static fn (array $a, array $b): int => strcmp($a['extensions'], $b['extensions']) ?: version_compare($a['php'], $b['php']));
        $jobs = getJobs($tests, $operatingSystems);
        if (count($jobs) > MAX_JOBS_PER_MATRIX) {
            throw new \RuntimeException('Too many jobs (' . count($jobs) . '): GitHub Actions supports up to ' . MAX_JOBS_PER_MATRIX . ' jobs per matrix');
        }
        // Not the operating systems: they may be many, and the size of an environment variable is limited
        writeOutput('tests', array_map(static fn (array $test): array => ['extensions' => $test['extensions'], 'php' => $test['php'], 'zts' => $test['zts']] + ($test['options'] === [] ? [] : ['options' => $test['options']]) + ($test['group'] === '' ? [] : ['group' => $test['group']]) + ($test['arch'] === null ? [] : ['arch' => $test['arch']]), $tests));
        writeOutput('jobs', $jobs);
    } catch (InvalidRequestException $x) {
        fwrite(STDERR, $x->getMessage() . "\n");

        return 1;
    } catch (\Throwable $x) {
        fwrite(STDERR, rtrim((string) $x) . "\n");

        return 1;
    }

    return 0;
}

exit(main(Argv::getScriptArgv()));
