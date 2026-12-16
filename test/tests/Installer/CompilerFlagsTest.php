<?php

namespace IPE\Test\Installer;

use IPE\Installer\CompilerFlags;
use IPE\Installer\CompilerFlags\Value;
use IPE\Test\Support\TestCase;

final class CompilerFlagsTest extends TestCase
{
    /**
     * @return void
     */
    public function testGet()
    {
        $flags = new CompilerFlags(['CFLAGS' => '-O2 -g0', 'CXXFLAGS' => new Value(['-O2'])]);
        self::assertSame('-O2 -g0', (string) $flags->get('CFLAGS'));
        self::assertSame('-O2', (string) $flags->get('CXXFLAGS'));
        self::assertTrue($flags->get('LDFLAGS')->isEmpty());
    }

    /**
     * @return void
     */
    public function testWithAppended()
    {
        $original = new CompilerFlags(['CFLAGS' => '-O2', 'CXXFLAGS' => '-O2']);
        $merged = $original->withAppended(new CompilerFlags(['CFLAGS' => '-Wno-foo', 'CPPFLAGS' => '-I/usr/src/php']));
        self::assertSame(['CFLAGS' => '-O2 -Wno-foo', 'CXXFLAGS' => '-O2', 'CPPFLAGS' => '-I/usr/src/php'], $merged->toEnvironment());
        self::assertSame(['CFLAGS' => '-O2', 'CXXFLAGS' => '-O2'], $original->toEnvironment());
    }

    /**
     * @return void
     */
    public function testEmptyVariablesAreNotInTheEnvironment()
    {
        self::assertSame(['CFLAGS' => '-O2'], (new CompilerFlags(['CFLAGS' => '-O2', 'CPPFLAGS' => '']))->toEnvironment());
    }

    /**
     * @return void
     */
    public function testUserFlagsComeLast()
    {
        putenv('CFLAGS=-DFOO');
        putenv('CXXFLAGS=');
        putenv('CPPFLAGS=-DBAR');
        try {
            $flags = (new CompilerFlags(['CFLAGS' => '-O2', 'CXXFLAGS' => '-O2', 'CPPFLAGS' => '']))->withUserFlags();
        } finally {
            putenv('CFLAGS');
            putenv('CXXFLAGS');
            putenv('CPPFLAGS');
        }
        self::assertSame(['CFLAGS' => '-O2 -DFOO', 'CXXFLAGS' => '-O2', 'CPPFLAGS' => '-DBAR'], $flags->toEnvironment());
    }
}
