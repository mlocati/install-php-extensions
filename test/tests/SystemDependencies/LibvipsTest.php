<?php

namespace IPE\Test\SystemDependencies;

use IPE\Exception;
use IPE\Filesystem;
use IPE\Installer\State;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies\libvips;
use IPE\SystemPackager;
use IPE\SystemPackager\Package;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class LibvipsTest extends TestCase
{
    /**
     * @param \IPE\SystemPackager\Package|null $availablePackage
     *
     * @return \IPE\SystemDependencies\libvips
     */
    private static function createDependency($availablePackage)
    {
        $packager = M::mock(SystemPackager::class)->shouldAllowMockingProtectedMethods();
        $packager->shouldReceive('validatePackageName')->andReturn(true);
        $packager->shouldReceive('ensureInitialized');
        $packager->shouldReceive('doFindAvailablePackage')->with('vips-devel', '')->andReturn($availablePackage);
        $os = M::mock(OS\AlmaLinux::class);
        $os->shouldReceive('getSystemPackager')->andReturn($packager);
        $os->shouldReceive('getDisplayName')->andReturn('AlmaLinux 10');

        return new libvips(M::mock(PHPInfo::class), $os, new Values());
    }

    /**
     * @return void
     */
    public function testEnterpriseLinuxWithVips()
    {
        $packages = self::createDependency(new Package('vips-devel', '8.19.0-1.el10.remi', 'vips'))->getSystemPackages(new State(M::mock(PHPInfo::class), M::mock(Filesystem::class)));
        self::assertSame(['vips'], $packages->getPersistent());
        self::assertSame(['vips-devel'], $packages->getVolatile());
    }

    /**
     * @return void
     */
    public function testEnterpriseLinuxWithoutVips()
    {
        $this->expectException(Exception\UnsupportedOS::class);
        $this->expectExceptionMessage('remi-safe');
        self::createDependency(null)->getSystemPackages(new State(M::mock(PHPInfo::class), M::mock(Filesystem::class)));
    }
}
