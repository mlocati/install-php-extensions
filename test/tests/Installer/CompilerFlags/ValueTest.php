<?php

namespace IPE\Test\Installer\CompilerFlags;

use IPE\Installer\CompilerFlags\Value;
use IPE\Test\Support\TestCase;

final class ValueTest extends TestCase
{
    /**
     * @return void
     */
    public function testEmptyItemsAreIgnored()
    {
        $value = new Value(['', ' -O2 ', '  ', '-include cstdint']);
        self::assertFalse($value->isEmpty());
        self::assertSame(['-O2', '-include cstdint'], $value->getFlags());
        self::assertSame('-O2 -include cstdint', (string) $value);
        self::assertTrue((new Value(['', ' ']))->isEmpty());
        self::assertSame('', (string) new Value());
    }

    /**
     * @return void
     */
    public function testInstancesAreImmutable()
    {
        $original = new Value(['-O2']);
        $appended = $original->withAppended(new Value(['-g0']));
        self::assertSame('-O2 -g0', (string) $appended);
        self::assertSame('-O2 -g0 -DFOO', (string) $appended->withAppended(['', ' -DFOO ']));
        self::assertSame('-O2', (string) $original);
    }
}
