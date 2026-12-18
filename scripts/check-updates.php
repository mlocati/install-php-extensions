<?php

declare(strict_types=1);

/*
 * Check whether the versions hardcoded in IPE have newer releases.
 * Syntax:
 *   php scripts/check-updates.php [--state-file=<path>]
 * With --state-file, the new versions and the errors already notified are stored in that file, and they won't be notified again.
 * Temporary problems (like websites that can't be reached) are reported as warnings.
 * Problems that require updating this script are reported as errors, and the exit code is 1.
 * Writes to the file specified by the GITHUB_OUTPUT environment variable (if set):
 * - message: the text to be notified (empty if there's nothing to be notified)
 * - completed: "yes" if the check completed (even with errors)
 */

namespace IPE\Scripts\CheckUpdates;

use IPE\CLI\Argv;
use IPE\Extensions;
use IPE\SystemDependencies;

set_error_handler(
    static function (int $errno, string $errstr, string $errfile = '', int $errline = 0): never {
        throw new \RuntimeException("Error {$errno}: {$errstr}" . ($errfile === '' ? '' : " in {$errfile}" . ($errline === 0 ? '' : " at line {$errline}")));
    },
    -1,
);

define('IPE_CLI_ROOT_DIR', dirname(__DIR__));

require_once IPE_CLI_ROOT_DIR . '/src/autoload.php';

const USER_AGENT = 'install-php-extensions update checker';

/**
 * The default maximum number of seconds for the connection and for the download.
 */
const DEFAULT_TIMEOUT = 30;

/**
 * The directories with the classes whose constants may contain hardcoded versions (relative to the root directory), and their namespaces.
 */
const SCANNED_DIRECTORIES = [
    'src/Extensions' => 'IPE\Extensions',
    'src/SystemDependencies' => 'IPE\SystemDependencies',
];

/**
 * A temporary problem (for example, a website that can't be reached).
 */
class ConnectionException extends \RuntimeException
{
}

/**
 * A problem that requires updating this script.
 */
class ActionRequiredException extends \RuntimeException
{
}

interface Source
{
    /**
     * @throws ConnectionException
     * @throws ActionRequiredException
     */
    public function getLatestVersion(): string;

    public function isNewer(string $latest, string $current): bool;

    public function getURL(): string;
}

/**
 * The highest stable version among the tags of a git repository.
 */
final readonly class GitTags implements Source
{
    /**
     * @param string $ignoreTags regular expression of the tags to be ignored (empty string: none)
     */
    public function __construct(
        private string $repository,
        private string $ignoreTags = '',
        private string $url = '',
    ) {
    }

    public function getLatestVersion(): string
    {
        $versions = [];
        foreach (array_keys(getGitRefs($this->repository)) as $ref) {
            if (!str_starts_with($ref, 'refs/tags/')) {
                continue;
            }
            $tag = substr($ref, strlen('refs/tags/'));
            if ($this->ignoreTags !== '' && preg_match($this->ignoreTags, $tag)) {
                continue;
            }
            $version = normalizeStableVersion($tag);
            if ($version !== null) {
                $versions[] = $version;
            }
        }

        return getHighestVersion($versions) ?? throw new ActionRequiredException("No stable version found in the tags of {$this->repository}");
    }

    public function isNewer(string $latest, string $current): bool
    {
        return version_compare($latest, getNumericPrefix($current)) > 0;
    }

    public function getURL(): string
    {
        if ($this->url !== '') {
            return $this->url;
        }

        return str_starts_with($this->repository, 'https://github.com/') ? "{$this->repository}/tags" : $this->repository;
    }
}

/**
 * The commit a git ref points to.
 */
final readonly class GitRef implements Source
{
    public function __construct(
        private string $repository,
        private string $ref,
        private string $url,
    ) {
    }

    public function getLatestVersion(): string
    {
        return getGitRefs($this->repository)[$this->ref] ?? throw new ActionRequiredException("Unable to find the ref {$this->ref} in {$this->repository}");
    }

    public function isNewer(string $latest, string $current): bool
    {
        return $latest !== $current;
    }

    public function getURL(): string
    {
        return $this->url;
    }
}

/**
 * The tag of the latest release of a GitHub repository.
 */
final readonly class GitHubRelease implements Source
{
    /**
     * @param string $repository 'owner/name'
     */
    public function __construct(
        private string $repository,
    ) {
    }

    public function getLatestVersion(): string
    {
        $headers = downloadExisting("https://github.com/{$this->repository}/releases/latest", headersOnly: true);
        if (!preg_match('/^location:.*\/releases\/tag\/(\S+)/im', $headers, $matches)) {
            throw new ActionRequiredException("Unable to detect the latest release of {$this->repository}");
        }

        return normalizeStableVersion($matches[1]) ?? throw new ActionRequiredException("The latest release of {$this->repository} is not a stable version: {$matches[1]}");
    }

    public function isNewer(string $latest, string $current): bool
    {
        return version_compare($latest, getNumericPrefix($current)) > 0;
    }

    public function getURL(): string
    {
        return "https://github.com/{$this->repository}/releases";
    }
}

/**
 * The highest version extracted from a web page with a regular expression.
 * The version is the "version" named group (or the first capturing group).
 * If the regular expression has a "suffix" named group, its value is appended to the version (<version>@<suffix>).
 */
final readonly class WebPage implements Source
{
    public function __construct(
        private string $url,
        private string $regex,
        private int $timeout = DEFAULT_TIMEOUT,
    ) {
    }

    public function getLatestVersion(): string
    {
        $html = downloadExisting($this->url, $this->timeout);
        $result = null;
        if (preg_match_all($this->regex, $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $version = $match['version'] ?? $match[1];
                if ($result === null || version_compare($version, getVersionWithoutSuffix($result)) > 0) {
                    $result = ($match['suffix'] ?? '') === '' ? $version : "{$version}@{$match['suffix']}";
                }
            }
        }

        return $result ?? throw new ActionRequiredException("Unable to detect the version in {$this->url}");
    }

    public function isNewer(string $latest, string $current): bool
    {
        return version_compare(getVersionWithoutSuffix($latest), getVersionWithoutSuffix($current)) > 0;
    }

    public function getURL(): string
    {
        return $this->url;
    }
}

/**
 * A version that we don't want to upgrade.
 */
final readonly class Frozen
{
    public function __construct(
        public string $reason,
    ) {
    }
}

/**
 * @return array<string, Source|Frozen> the keys are the constants with the hardcoded versions
 */
function getSources(): array
{
    $msodbcPage = 'https://learn.microsoft.com/en-us/sql/connect/odbc/linux-mac/installing-the-microsoft-odbc-driver-for-sql-server';
    $msodbcRegex = static fn (int $major): string => '%driver_apk="msodbcsql' . $major . '_(?<version>\d+(?:\.\d+)+-\d+)_[^"]*"\s+curl\b[^\n]*?download\.microsoft\.com/download/(?<suffix>[\w/-]+)/\$driver_apk%';

    return [
        Extensions\cassandra::class . '::NANO_COMMIT' => new Frozen('the following commits evolved into the ScyllaDB driver'),
        Extensions\cassandra::class . '::SCYLLADB_VERSION' => new GitTags('https://github.com/he4rt/scylladb-php-driver'),
        Extensions\geos::class . '::COMMIT' => new GitRef('https://github.com/libgeos/php-geos', 'HEAD', 'https://github.com/libgeos/php-geos/commits'),
        Extensions\ion::class . '::IONC_VERSION' => new GitTags('https://github.com/amzn/ion-c', '/^v1\.4\.0$/'),
        Extensions\lz4::class . '::VERSION' => new GitTags('https://github.com/kjdev/php-ext-lz4'),
        Extensions\pdo_snowflake::class . '::VERSION' => new GitHubRelease('snowflakedb/pdo_snowflake'),
        Extensions\snappy::class . '::VERSION' => new GitTags('https://github.com/kjdev/php-ext-snappy'),
        Extensions\snuffleupagus::class . '::VERSION' => new GitTags('https://github.com/jvoisin/snuffleupagus'),
        Extensions\spx::class . '::VERSION' => new GitTags('https://github.com/NoiseByNorthwest/php-spx'),
        Extensions\v8js::class . '::COMMIT' => new GitRef('https://github.com/phpv8/v8js', 'refs/heads/php8', 'https://github.com/phpv8/v8js/commits/php8'),
        Extensions\yajl_stream::class . '::VERSION' => new GitTags('https://github.com/vlydev/php-yajl-stream'),
        Extensions\zmq::class . '::COMMIT' => new GitRef('https://github.com/zeromq/php-zmq', 'refs/heads/master', 'https://github.com/zeromq/php-zmq/commits/master'),
        SystemDependencies\libaom::class . '::VERSION' => new Frozen('compiled only on old systems: libaom 3.12.1+ requires cmake 3.16 (Debian Buster has cmake 3.13)'),
        SystemDependencies\libavif::class . '::VERSION' => new Frozen('compiled only on old systems: libavif 1.4.0+ requires cmake 3.22 (Debian Buster has cmake 3.13)'),
        SystemDependencies\libcassandra::class . '::VERSION' => new GitTags('https://github.com/apache/cassandra-cpp-driver'),
        SystemDependencies\libcmark::class . '::VERSION' => new GitTags('https://github.com/commonmark/cmark'),
        SystemDependencies\libdatrie::class . '::VERSION' => new GitTags('https://github.com/tlwg/libdatrie'),
        SystemDependencies\libenchant::class . '::VERSION' => new Frozen('1.6.1 is the last 1.x version (PHP < 8.0 does not support libenchant 2)'),
        SystemDependencies\libfbclient::class . '::VERSION' => new GitTags('https://github.com/FirebirdSQL/firebird', url: 'https://github.com/FirebirdSQL/firebird/releases'),
        SystemDependencies\libfbclient::class . '::VERSION_OLD' => new Frozen('the last 2.x version, for the old systems'),
        SystemDependencies\libgearman::class . '::VERSION' => new GitTags('https://github.com/gearman/gearmand'),
        SystemDependencies\libhattrie::class . '::VERSION' => new GitTags('https://github.com/Tessil/hat-trie'),
        SystemDependencies\libidnkit::class . '::VERSION' => new WebPage('https://jprs.co.jp/idn/', '/\bidnkit-(\d+(?:\.\d+)+)/'),
        SystemDependencies\libip2location::class . '::VERSION' => new GitTags('https://github.com/chrislim2888/IP2Location-C-Library'),
        SystemDependencies\libmpdec::class . '::VERSION' => new WebPage('https://www.bytereef.org/mpdecimal/download.html', '/\bmpdecimal-(\d+(?:\.\d+)+)\.tar\.gz\b/'),
        SystemDependencies\libthai::class . '::VERSION' => new GitTags('https://github.com/tlwg/libthai'),
        SystemDependencies\libtomcrypt::class . '::VERSION' => new GitTags('https://github.com/libtom/libtomcrypt'),
        SystemDependencies\libtommath::class . '::VERSION' => new GitTags('https://github.com/libtom/libtommath'),
        SystemDependencies\libxcrypt::class . '::VERSION' => new GitTags('https://github.com/besser82/libxcrypt'),
        SystemDependencies\libxdiff::class . '::VERSION' => new WebPage('http://www.xmailserver.org/xdiff-lib.html', '/\blibxdiff-(\d+(?:\.\d+)+)\.tar\.gz\b/', 60),
        SystemDependencies\libyuv::class . '::VERSION' => new Frozen('compiled only on old systems, together with libaom and libavif'),
        SystemDependencies\libzookeeper::class . '::VERSION' => new WebPage('https://downloads.apache.org/zookeeper/stable/', '/\bapache-zookeeper-(?<version>\d+(?:\.\d+)+)\.tar\.gz\b/'),
        SystemDependencies\msodbcsql::class . '::APK_VERSION_17' => new WebPage($msodbcPage, $msodbcRegex(17)),
        SystemDependencies\msodbcsql::class . '::APK_VERSION_17_OLD_LIBSTDCPP' => new Frozen('the last version compatible with the old libstdc++ of Alpine'),
        SystemDependencies\msodbcsql::class . '::APK_VERSION_18' => new WebPage($msodbcPage, $msodbcRegex(18)),
        SystemDependencies\msodbcsql::class . '::APK_VERSION_18_OLD_LIBSTDCPP' => new Frozen('the last version compatible with the old libstdc++ of Alpine'),
    ];
}

function isGitHubActions(): bool
{
    return getenv('GITHUB_ACTIONS') === 'true';
}

function logInfo(string $message): void
{
    fwrite(STDERR, $message . "\n");
}

function logWarning(string $message): void
{
    if (isGitHubActions()) {
        // See https://docs.github.com/en/actions/reference/workflows-and-actions/workflow-commands#setting-a-warning-message
        fwrite(STDOUT, '::warning::' . strtr($message, ['%' => '%25', "\r" => '%0D', "\n" => '%0A']) . "\n");
    } else {
        fwrite(STDERR, "WARNING: {$message}\n");
    }
}

function logError(string $message): void
{
    if (isGitHubActions()) {
        // See https://docs.github.com/en/actions/reference/workflows-and-actions/workflow-commands#setting-an-error-message
        fwrite(STDOUT, '::error::' . strtr($message, ['%' => '%25', "\r" => '%0D', "\n" => '%0A']) . "\n");
    } else {
        fwrite(STDERR, "ERROR: {$message}\n");
    }
}

/**
 * @throws ConnectionException
 * @throws ActionRequiredException
 *
 * @return string|null NULL if the resource does not exist (HTTP 404)
 */
function download(string $url, int $timeout = DEFAULT_TIMEOUT, bool $headersOnly = false): ?string
{
    if ($url === '') {
        throw new ActionRequiredException('Empty URL');
    }
    $curl = curl_init();
    curl_setopt_array($curl, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => !$headersOnly,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => $timeout,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_ENCODING => '',
        CURLOPT_USERAGENT => USER_AGENT,
        CURLOPT_NOBODY => $headersOnly,
        CURLOPT_HEADER => $headersOnly,
    ]);
    $response = curl_exec($curl);
    if (!is_string($response)) {
        throw new ConnectionException("Failed to download {$url}: " . curl_error($curl));
    }
    $httpCode = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if ($httpCode === 404) {
        return null;
    }
    // When retrieving only the headers, we don't follow the redirects
    if ($httpCode < 200 || $httpCode >= ($headersOnly ? 400 : 300)) {
        throw new ConnectionException("Failed to download {$url}: HTTP status code {$httpCode}");
    }

    return $response;
}

/**
 * @throws ConnectionException
 * @throws ActionRequiredException if the resource does not exist (HTTP 404)
 */
function downloadExisting(string $url, int $timeout = DEFAULT_TIMEOUT, bool $headersOnly = false): string
{
    return download($url, $timeout, $headersOnly) ?? throw new ActionRequiredException("Failed to download {$url}: not found");
}

/**
 * Retrieve the references of a remote git repository, using the "smart HTTP" protocol.
 *
 * @throws ConnectionException
 * @throws ActionRequiredException
 *
 * @return array<string, string> keys are the ref names, values are the commit hashes
 */
function getGitRefs(string $repository): array
{
    /** @var array<string, array<string, string>> $cache */
    static $cache = [];
    if (isset($cache[$repository])) {
        return $cache[$repository];
    }
    $url = rtrim($repository, '/');
    if (str_starts_with($url, 'https://github.com/') && !str_ends_with($url, '.git')) {
        $url .= '.git';
    }
    $response = downloadExisting("{$url}/info/refs?service=git-upload-pack");
    if (!preg_match_all('/([0-9a-f]{40}) ([^\s\x00]+)/', $response, $matches, PREG_SET_ORDER)) {
        throw new ActionRequiredException("Failed to parse the git refs of {$repository}");
    }
    $refs = [];
    foreach ($matches as [, $hash, $ref]) {
        if (str_ends_with($ref, '^{}')) {
            // Peeled tags: use the hash of the commit instead of the hash of the annotated tag
            $refs[substr($ref, 0, -3)] = $hash;
        } elseif (!isset($refs[$ref])) {
            $refs[$ref] = $hash;
        }
    }

    return $cache[$repository] = $refs;
}

/**
 * Normalize a version, returning NULL if it's not a stable version.
 *
 * @example '1.2.3' => '1.2.3'
 * @example 'v1.2.3' => '1.2.3'
 * @example 'R2_5_9' => NULL
 * @example '1.2.3-rc1' => NULL
 */
function normalizeStableVersion(string $version): ?string
{
    return preg_match('/^v?(\d+(?:\.\d+)+)$/i', $version, $matches) ? $matches[1] : null;
}

/**
 * @example '5.0.4.1812-0' => '5.0.4.1812'
 */
function getNumericPrefix(string $version): string
{
    return preg_match('/^\d+(?:\.\d+)*/', $version, $matches) ? $matches[0] : $version;
}

/**
 * @example '1.2.3@abc/def' => '1.2.3'
 */
function getVersionWithoutSuffix(string $version): string
{
    return explode('@', $version, 2)[0];
}

/**
 * @param string[] $versions
 */
function getHighestVersion(array $versions): ?string
{
    $result = null;
    foreach ($versions as $version) {
        if ($result === null || version_compare($version, $result) > 0) {
            $result = $version;
        }
    }

    return $result;
}

/**
 * @return array<string, \ReflectionClassConstant> the constants that look like hardcoded versions or commits
 */
function findVersionConstants(): array
{
    $result = [];
    foreach (SCANNED_DIRECTORIES as $directory => $namespace) {
        foreach (glob(IPE_CLI_ROOT_DIR . "/{$directory}/*.php") ?: [] as $file) {
            $className = $namespace . '\\' . basename($file, '.php');
            if (!class_exists($className)) {
                continue;
            }
            $class = new \ReflectionClass($className);
            foreach ($class->getReflectionConstants() as $constant) {
                if ($constant->getDeclaringClass()->getName() !== $class->getName() || !preg_match('/(?:^|_)(?:VERSION|COMMIT)(?:_|$)/', $constant->getName())) {
                    continue;
                }
                $value = $constant->getValue();
                if (is_string($value) && preg_match('/^(?:\d+(?:\.\d+)+|[0-9a-f]{40})\b/', $value)) {
                    $result[$class->getName() . '::' . $constant->getName()] = $constant;
                }
            }
        }
    }

    return $result;
}

/**
 * @param array<string, Source|Frozen> $sources
 *
 * @return string[] the problems found
 */
function checkConsistency(array $sources): array
{
    $found = findVersionConstants();
    $errors = [];
    foreach (array_diff_key($found, $sources) as $constant => $_) {
        $errors[] = "The constant {$constant} looks like a hardcoded version, but it's not handled by scripts/check-updates.php";
    }
    foreach (array_diff_key($sources, $found) as $constant => $_) {
        $errors[] = "scripts/check-updates.php refers to the constant {$constant}, which doesn't exist or doesn't look like a version";
    }
    // They change without notice, so they aren't part of the public API
    foreach (array_intersect_key($found, $sources) as $constant => $reflection) {
        if (!str_contains((string) $reflection->getDocComment(), '@internal')) {
            $errors[] = "The constant {$constant} must be marked as @internal";
        }
    }

    return $errors;
}

/**
 * @throws \JsonException
 *
 * @return array{versions: array<string, string>, errors: string[]}
 */
function readState(string $stateFile): array
{
    $result = [
        'versions' => [],
        'errors' => [],
    ];
    if ($stateFile === '' || !is_file($stateFile)) {
        return $result;
    }
    $state = json_decode((string) file_get_contents($stateFile), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($state)) {
        return $result;
    }
    if (is_array($state['versions'] ?? null)) {
        foreach ($state['versions'] as $constant => $version) {
            if (is_string($constant) && is_string($version)) {
                $result['versions'][$constant] = $version;
            }
        }
    }
    if (is_array($state['errors'] ?? null)) {
        foreach ($state['errors'] as $error) {
            if (is_string($error)) {
                $result['errors'][] = $error;
            }
        }
    }

    return $result;
}

/**
 * @param array{versions: array<string, string>, errors: string[]} $state
 */
function writeState(string $stateFile, array $state): void
{
    if ($stateFile === '') {
        return;
    }
    ksort($state['versions']);
    sort($state['errors']);
    file_put_contents($stateFile, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
}

function setGitHubOutput(string $name, string $value): void
{
    $file = (string) getenv('GITHUB_OUTPUT');
    if ($file === '') {
        return;
    }
    $delimiter = 'EOF_' . md5($value);
    file_put_contents($file, "{$name}<<{$delimiter}\n{$value}\n{$delimiter}\n", FILE_APPEND);
}

/**
 * @example 'IPE\SystemDependencies\libthai::VERSION' => 'libthai'
 * @example 'IPE\Extensions\cassandra::SCYLLADB_VERSION' => 'cassandra (SCYLLADB_VERSION)'
 */
function describeConstant(string $constant): string
{
    [$class, $name] = explode('::', $constant, 2);
    $class = substr($class, (int) strrpos($class, '\\') + 1);

    return $name === 'VERSION' ? $class : "{$class} ({$name})";
}

/**
 * @param non-empty-list<string> $argv
 *
 * @throws \JsonException
 */
function main(array $argv): int
{
    $stateFile = '';
    foreach (array_slice($argv, 1) as $arg) {
        if (str_starts_with($arg, '--state-file=')) {
            $stateFile = substr($arg, strlen('--state-file='));
        } else {
            fwrite(STDERR, "Syntax: {$argv[0]} [--state-file=<path>]\n");

            return 1;
        }
    }
    $oldState = readState($stateFile);
    $newState = [
        'versions' => [],
        'errors' => [],
    ];
    $sources = getSources();
    $errors = checkConsistency($sources);
    $updates = [];
    foreach ($sources as $constant => $source) {
        if ($source instanceof Frozen) {
            continue;
        }
        $current = defined($constant) ? constant($constant) : null;
        if (!is_string($current)) {
            $errors[] = "The constant {$constant} is not defined or is not a string";
            continue;
        }
        $name = describeConstant($constant);
        try {
            $latest = $source->getLatestVersion();
        } catch (ConnectionException|ActionRequiredException $x) {
            if ($x instanceof ConnectionException) {
                logWarning("{$name}: {$x->getMessage()}");
            } else {
                $errors[] = "{$name}: {$x->getMessage()}";
            }
            if (isset($oldState['versions'][$constant])) {
                $newState['versions'][$constant] = $oldState['versions'][$constant];
            }
            continue;
        }
        if (!$source->isNewer($latest, $current)) {
            logInfo("- {$name}: {$current} is up to date");
            continue;
        }
        logInfo("- {$name}: {$current} => {$latest}");
        $newState['versions'][$constant] = $latest;
        if (($oldState['versions'][$constant] ?? '') !== $latest) {
            $updates[] = "- {$name}: we use {$current}, {$latest} is available\n  {$source->getURL()}";
        }
    }
    foreach ($errors as $error) {
        logError($error);
    }
    $newState['errors'] = $errors;
    $newErrors = array_diff($errors, $oldState['errors']);
    $message = [];
    if ($updates !== []) {
        $message[] = "New versions of the dependencies of install-php-extensions:\n" . implode("\n", $updates);
    }
    if ($newErrors !== []) {
        $message[] = "Problems found while checking the dependencies of install-php-extensions:\n- " . implode("\n- ", $newErrors);
    }
    writeState($stateFile, $newState);
    setGitHubOutput('message', implode("\n\n", $message));
    setGitHubOutput('completed', 'yes');
    if ($message === []) {
        logInfo('Nothing to be notified.');
    } else {
        logInfo("\n" . implode("\n\n", $message));
    }

    return $errors === [] ? 0 : 1;
}

exit(main(Argv::getScriptArgv()));
