<?php

namespace IPE\Test\Extensions;

use IPE\Extensions\pdo_sqlsrv;
use IPE\Extensions\sqlsrv;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies\msodbcsql;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class SqlsrvTest extends TestCase
{
    /**
     * @return void
     */
    public function testDriverWithSystemPackage()
    {
        foreach ([new sqlsrv(M::mock(PHPInfo::class), M::mock(OS\Debian::class)), new pdo_sqlsrv(M::mock(PHPInfo::class), M::mock(OS\Debian::class))] as $extension) {
            self::assertSame([msodbcsql::HANDLE], $extension->getSystemDependenciesWithSystemPackage());
        }
    }
}
