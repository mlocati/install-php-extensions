<?php

namespace IPE\Test\Extensions;

use IPE\Extensions\imagick;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class ImagickTest extends TestCase
{
    /**
     * @return void
     */
    public function testSameSystemDependenciesWithSystemPackage()
    {
        $extension = new imagick(M::mock(PHPInfo::class), M::mock(OS\Debian::class));
        $handles = [SystemDependencies\libimagemagick::HANDLE, SystemDependencies\libheif::HANDLE, SystemDependencies\ghostscript::HANDLE];
        self::assertSame($handles, $extension->getRequiredSystemDependencies('3.8.1', new Values()));
        self::assertSame($handles, $extension->getSystemDependenciesWithSystemPackage());
    }
}
