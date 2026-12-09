<?php

namespace IPE\CLI;

final class Environment
{
    /**
     * Prepare the environment for the CLI scripts.
     *
     * @throws \RuntimeException
     *
     * @return void
     */
    public static function prepare()
    {
        self::checkSAPI();
        self::disableOutputBuffering();
        self::allowExit();
    }

    /**
     * Get the warnings about the PHP that's running the CLI scripts.
     *
     * @return list<non-empty-string>
     */
    public static function getWarnings()
    {
        $result = [];
        $warning = self::getNewRelicDaemonWarning(extension_loaded('newrelic'), ini_get('newrelic.daemon.dont_launch'));
        if ($warning !== '') {
            $result[] = $warning;
        }

        return $result;
    }

    /**
     * @param bool $loaded is the newrelic extension loaded?
     * @param string|false $dontLaunch the value of the newrelic.daemon.dont_launch setting
     *
     * @return string empty string if the agent can't have launched its daemon
     */
    public static function getNewRelicDaemonWarning($loaded, $dontLaunch)
    {
        // 1: only the web SAPIs launch the daemon, 3: nobody launches it
        if (!$loaded || in_array((int) $dontLaunch, [1, 3], true)) {
            return '';
        }

        // The agent launches the daemon when PHP starts: we can't prevent it
        return "The New Relic agent loaded in the PHP that's running this script may have launched its daemon, which keeps running: to avoid it, use php -d newrelic.daemon.dont_launch=3 to run this script";
    }

    /**
     * @throws \RuntimeException
     *
     * @return void
     */
    private static function checkSAPI()
    {
        if (!in_array(PHP_SAPI, ['cli', 'phpdbg', 'embed', 'micro'], true)) {
            // Not fwrite(STDERR) and exit(): STDERR is defined only by the CLI SAPIs
            throw new \RuntimeException('This script may only be invoked from a command line.');
        }
    }

    /**
     * Show the output immediately.
     *
     * @return void
     */
    private static function disableOutputBuffering()
    {
        if (function_exists('ob_get_level')) {
            while (ob_get_level()) {
                ob_end_flush();
            }
        }
        if (function_exists('ob_implicit_flush')) {
            ob_implicit_flush();
        }
    }

    /**
     * The uopz extension may ignore the exit calls: the CLI scripts would continue running after exit().
     *
     * @throws \RuntimeException if uopz ignores the exit calls and they can't be allowed
     *
     * @return void
     */
    private static function allowExit()
    {
        if (!extension_loaded('uopz') || ini_get('uopz.disable') || ini_get('uopz.exit')) {
            return;
        }
        if (!function_exists('uopz_allow_exit')) {
            // Not an IPE exception: the scripts catch them and call exit(), which uopz would ignore
            throw new \RuntimeException('The uopz extension ignores the exit calls: please disable it, or set uopz.exit=1');
        }
        uopz_allow_exit(true);
    }
}
