<?php

namespace IPE\Filesystem\Downloader;

use IPE\Exception;
use IPE\Filesystem\Downloader;
use IPE\Filesystem\DownloaderWithHeaders;

final class Headers
{
    /**
     * @throws \IPE\Exception\IO
     *
     * @return \IPE\Filesystem\DownloaderWithHeaders
     */
    public static function requireSupport(Downloader $downloader)
    {
        if (!$downloader instanceof DownloaderWithHeaders) {
            throw new Exception\IO('The available downloader does not support custom HTTP headers: install curl, GNU wget, or the curl or openssl PHP extension');
        }

        return $downloader;
    }

    /**
     * @param array<string, string> $headers the keys are the names of the headers
     *
     * @throws \IPE\Exception\InvalidArgument if a header could inject other headers, or other options in the configuration files of curl and wget
     *
     * @return list<non-empty-string>
     */
    public static function format(array $headers)
    {
        $result = [];
        foreach ($headers as $name => $value) {
            if (!preg_match('/^[A-Za-z0-9-]+$/D', $name)) {
                throw new Exception\InvalidArgument('Invalid name of an HTTP header');
            }
            // The value may be secret: don't show it
            if (!preg_match('/^[\x21-\x7E]([\x20-\x7E]*[\x21-\x7E])?$/D', $value)) {
                throw new Exception\InvalidArgument("Invalid value of the HTTP header {$name}");
            }
            $result[] = "{$name}: {$value}";
        }

        return $result;
    }
}
