<?php

namespace IPE\Filesystem\Downloader;

use IPE\Exception;
use IPE\Filesystem;
use IPE\Filesystem\Command;
use IPE\Filesystem\DownloaderWithHeaders;

final class WithCurlCommand extends WithCommand implements DownloaderWithHeaders
{
    /**
     * @param array{proxy?: string, insecure?: bool} $config
     *
     * @throws \IPE\Exception\IO
     *
     * @return static|null
     */
    public static function createIfAvailable(array $config, Filesystem $fs, \IPE\Logger $logger)
    {
        $command = $fs->resolveCommand('curl');
        if ($command !== '') {
            list($rc, $output) = $fs->run(Command::create($command, ['--version']));
            if ($rc === 0 && preg_match('/^curl \d+\.\d/', $output)) {
                return new self($command, $config, $fs, $logger);
            }
        }

        return null;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Filesystem\DownloaderWithHeaders::saveAsWithHeaders()
     */
    public function saveAsWithHeaders($url, $filename, array $headers)
    {
        $configDir = $this->fs->createVolatileDirectory();
        $config = '';
        foreach (Headers::format($headers) as $header) {
            $config .= 'header = "' . addcslashes($header, '"\\') . "\"\n";
        }
        $configFile = $this->writePrivateFile($configDir, $config);
        $this->download($url, $filename, ['--max-redirs', '0', '--config', $configFile]);
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Filesystem\Downloader\WithCommand::buildDownloadArguments()
     */
    protected function buildDownloadArguments($url, $filename)
    {
        $args = [
            // Don't show the progress meter and the error messages...
            '-s',
            // ...but show the error messages
            '-S',
            // Follow the redirects
            '-L',
            // Fail on HTTP errors
            '-f',
            // User-Agent header
            '-A', $this->buildUserAgent('CurlCommand'),
            // Save to file
            '--output', $filename,
        ];
        if ($this->hasProxy()) {
            // Use the proxy
            $args[] = '--proxy';
            $args[] = $this->getProxyUrl();
            if ($this->hasProxyAuthentication()) {
                // Proxy credentials
                $args[] = '--proxy-user';
                $args[] = $this->getProxyUserPassword();
            }
        }
        if ($this->isInsecure()) {
            // Don't validate the server certificate
            $args[] = '--insecure';
        }
        $args[] = $url;

        return $args;
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Filesystem\Downloader\WithCommand::getErrorResponseClass()
     */
    protected function getErrorResponseClass($rc, $output)
    {
        // 22: The requested URL was not found or returned another error with the HTTP error code being 400 or above
        // See https://everything.curl.dev/cmdline/exitcode.html
        // The curl 8.7.1 of macOS returns 56 with HTTP/2
        $httpError = $rc === 22 || ($rc === 56 && strpos($output, 'The requested URL returned error:') !== false);
        if ($httpError && preg_match('/\b404\b/', $output)) {
            return Exception\IO\NotFound::class;
        }
        if ($httpError && preg_match('/\b403\b/', $output)) {
            return Exception\IO\Forbidden::class;
        }

        return parent::getErrorResponseClass($rc, $output);
    }
}
