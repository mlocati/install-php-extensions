<?php

namespace IPE\Test\Service;

use IPE\Filesystem;
use IPE\Service\PHPCommand;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class PHPCommandTest extends TestCase
{
    /**
     * @return void
     */
    public function testCreate()
    {
        $command = PHPCommand::create('/usr/bin/php', ['-m']);
        self::assertSame('/usr/bin/php', $command->getCommand());
        self::assertSame(['-d', 'xdebug.mode=off', '-d', 'newrelic.daemon.dont_launch=3', '-m'], $command->getArguments());
    }

    /**
     * @return void
     */
    public function testShowingErrors()
    {
        $command = PHPCommand::createShowingErrors('/usr/bin/php', ['-m']);
        self::assertSame('/usr/bin/php', $command->getCommand());
        self::assertSame(
            [
                '-d', 'xdebug.mode=off',
                '-d', 'newrelic.daemon.dont_launch=3',
                '-d', 'display_startup_errors=1',
                '-d', 'display_errors=1',
                '-d', 'error_reporting=-1',
                '-m',
            ],
            $command->getArguments()
        );
    }

    /**
     * @return array<array{string, string}>
     */
    public static function provideHidingErrorsCases()
    {
        return [
            ['/', 'display_errors=/dev/null'],
            ['\\', 'display_errors=NULL'],
        ];
    }

    /**
     * @dataProvider provideHidingErrorsCases
     *
     * @param string $directorySeparator
     * @param string $displayErrors
     *
     * @return void
     */
    public function testHidingErrors($directorySeparator, $displayErrors)
    {
        $fs = M::mock(Filesystem::class);
        $fs->shouldReceive('getDirectorySeparator')->andReturn($directorySeparator);
        $command = PHPCommand::createHidingErrors('/usr/bin/php', ['-m'], $fs);
        self::assertSame('/usr/bin/php', $command->getCommand());
        self::assertSame(
            [
                '-d', 'xdebug.mode=off',
                '-d', 'newrelic.daemon.dont_launch=3',
                '-d', 'display_startup_errors=0',
                '-d', 'error_reporting=0',
                '-d', $displayErrors,
                '-d', 'xdebug.default_enable=0',
                '-d', 'xdebug.remote_autostart=0',
                '-d', 'xdebug.remote_enable=0',
                '-d', 'xdebug.remote_host=unix:///dev/null',
                '-d', 'xdebug.profiler_enable=0',
                '-m',
            ],
            $command->getArguments()
        );
    }
}
