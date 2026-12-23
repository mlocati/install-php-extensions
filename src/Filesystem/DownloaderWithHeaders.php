<?php

namespace IPE\Filesystem;

/**
 * Interface for downloaders that can send custom HTTP headers.
 */
interface DownloaderWithHeaders extends Downloader
{
    /**
     * Save a file, sending additional HTTP headers.
     * The headers may contain credentials: they are not logged, and redirects are errors so that they never reach another server.
     *
     * @param non-empty-string $url
     * @param non-empty-string $filename
     * @param array<non-empty-string, non-empty-string> $headers the keys are the names of the headers
     *
     * @throws \IPE\Exception\InvalidArgument
     * @throws \IPE\Exception\IO
     *
     * @return void
     */
    public function saveAsWithHeaders($url, $filename, array $headers);
}
