<?php

namespace IPE\Service;

use IPE\Filesystem;
use IPE\Filesystem\Command;

/**
 * Creates the commands that IPE uses to run PHP.
 */
final class PHPCommand
{
    /**
     * @param non-empty-string $phpBin
     * @param list<string> $arguments
     *
     * @return \IPE\Filesystem\Command
     */
    public static function create($phpBin, array $arguments)
    {
        // The settings of modules that aren't loaded are ignored
        return Command::create($phpBin, array_merge(
            [
                '-d', 'xdebug.mode=off',
                // The daemon launched by the New Relic agent would outlive IPE
                '-d', 'newrelic.daemon.dont_launch=3',
            ],
            $arguments
        ));
    }

    /**
     * @param non-empty-string $phpBin
     * @param list<string> $arguments
     *
     * @return \IPE\Filesystem\Command
     */
    public static function createShowingErrors($phpBin, array $arguments)
    {
        return self::create($phpBin, array_merge(
            [
                '-d', 'display_startup_errors=1',
                '-d', 'display_errors=1',
                '-d', 'error_reporting=-1',
            ],
            $arguments
        ));
    }

    /**
     * @param non-empty-string $phpBin
     * @param list<string> $arguments
     *
     * @return \IPE\Filesystem\Command
     */
    public static function createHidingErrors($phpBin, array $arguments, Filesystem $fs)
    {
        return self::create($phpBin, array_merge(
            [
                '-d', 'display_startup_errors=0',
                '-d', 'error_reporting=0',
                '-d', $fs->getDirectorySeparator() === '\\' ? 'display_errors=NULL' : 'display_errors=/dev/null',
                // Xdebug2 (Xdebug3 complains about these settings when the errors are reported)
                '-d', 'xdebug.default_enable=0',
                '-d', 'xdebug.remote_autostart=0',
                '-d', 'xdebug.remote_enable=0',
                '-d', 'xdebug.remote_host=unix:///dev/null',
                '-d', 'xdebug.profiler_enable=0',
            ],
            $arguments
        ));
    }
}
