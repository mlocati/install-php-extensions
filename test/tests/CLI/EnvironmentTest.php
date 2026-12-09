<?php

namespace IPE\Test\CLI;

use IPE\CLI\Environment;
use IPE\Test\Support\TestCase;

final class EnvironmentTest extends TestCase
{
    /**
     * @return array<array{bool, string|false, bool}>
     */
    public static function provideNewRelicDaemonWarningCases()
    {
        return [
            [false, false, false],
            [false, '0', false],
            [true, false, true],
            [true, '', true],
            [true, '0', true],
            [true, '1', false],
            [true, '2', true],
            [true, '3', false],
        ];
    }

    /**
     * @dataProvider provideNewRelicDaemonWarningCases
     *
     * @param bool $loaded
     * @param string|false $dontLaunch
     * @param bool $expectWarning
     *
     * @return void
     */
    public function testNewRelicDaemonWarning($loaded, $dontLaunch, $expectWarning)
    {
        $warning = Environment::getNewRelicDaemonWarning($loaded, $dontLaunch);
        if ($expectWarning) {
            self::assertStringContainsString('newrelic.daemon.dont_launch=3', $warning);
        } else {
            self::assertSame('', $warning);
        }
    }

    /**
     * @return void
     */
    public function testWarnings()
    {
        if (extension_loaded('newrelic')) {
            self::markTestSkipped('The newrelic extension is loaded');
        }
        self::assertSame([], Environment::getWarnings());
    }
}
