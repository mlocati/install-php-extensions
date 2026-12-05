<?php

namespace IPE\Test\Extensions;

use IPE\Extensions\ecma_intl;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class EcmaIntlTest extends TestCase
{
    /**
     * @return void
     */
    public function testSystemDependencies()
    {
        $php = M::mock(PHPInfo::class);
        self::assertSame([SystemDependencies\libicu::HANDLE], (new ecma_intl($php, M::mock(OS\Debian::class)))->getRequiredSystemDependencies('', new Values()));
    }
}
