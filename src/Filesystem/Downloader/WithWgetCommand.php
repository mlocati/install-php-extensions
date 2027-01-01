<?php

namespace IPE\Filesystem\Downloader;

use IPE\Exception;
use IPE\Filesystem;
use IPE\Filesystem\Command;
use IPE\Filesystem\DownloaderWithHeaders;

final class WithWgetCommand extends WithCommand implements DownloaderWithHeaders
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
        $command = $fs->resolveCommand('wget');
        if ($command !== '') {
            list($rc, $output) = $fs->run(Command::create($command, ['--version']));
            if ($rc === 0 && preg_match('/^(\w+ )?wget \d+\.\d/im', $output)) {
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
            $config .= "header = {$header}\n";
        }
        $configFile = $this->writePrivateFile($configDir, $config);
        $this->download($url, $filename, ['--max-redirect=0', "--config={$configFile}"]);
    }

    /**
     * {@inheritdoc}
     *
     * @see \IPE\Filesystem\Downloader\WithCommand::buildDownloadArguments()
     */
    protected function buildDownloadArguments($url, $filename)
    {
        $args = [
            // Print only the errors and a single line for each download
            '-nv',
            // User-Agent header
            '-U', $this->buildUserAgent('WgetCommand'),
            // Save to file
            '-O', $filename,
        ];
        if ($this->hasProxy()) {
            $proxyUrl = $this->getProxyUrl(true);
            $args = array_merge($args, [
                // Use the proxy, for both HTTPS and HTTP
                '-e', 'use_proxy=yes',
                '-e', "https_proxy={$proxyUrl}",
                '-e', "http_proxy={$proxyUrl}",
            ]);
        }
        if ($this->isInsecure()) {
            // Don't validate the server certificate
            $args[] = '--no-check-certificate';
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
        // 8: Server issued an error response
        // See https://www.gnu.org/software/wget/manual/html_node/Exit-Status.html
        if ($rc === 8 && preg_match('/ERROR 404\b/i', $output)) {
            return Exception\IO\NotFound::class;
        }
        if ($rc === 8 && preg_match('/ERROR 403\b/i', $output)) {
            return Exception\IO\Forbidden::class;
        }

        return parent::getErrorResponseClass($rc, $output);
    }
}
