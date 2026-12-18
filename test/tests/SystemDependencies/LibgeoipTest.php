<?php

namespace IPE\Test\SystemDependencies;

use IPE\Exception;
use IPE\Filesystem;
use IPE\Installer\State;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies\libgeoip;
use IPE\SystemPackager;
use IPE\SystemPackager\Package;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class LibgeoipTest extends TestCase
{
    /**
     * @param \IPE\SystemPackager\Package|null $availablePackage
     *
     * @return \IPE\SystemDependencies\libgeoip
     */
    private static function createDependency($availablePackage)
    {
        $packager = M::mock(SystemPackager::class)->shouldAllowMockingProtectedMethods();
        $packager->shouldReceive('validatePackageName')->andReturn(true);
        $packager->shouldReceive('ensureInitialized');
        $packager->shouldReceive('doFindAvailablePackage')->with('GeoIP-devel', '')->andReturn($availablePackage);
        $os = M::mock(OS\AlmaLinux::class);
        $os->shouldReceive('getSystemPackager')->andReturn($packager);
        $os->shouldReceive('getDisplayName')->andReturn('AlmaLinux 10');

        return new libgeoip(M::mock(PHPInfo::class), $os, new Values());
    }

    /**
     * @return void
     */
    public function testEnterpriseLinuxWithGeoIP()
    {
        $packages = self::createDependency(new Package('GeoIP-devel', '1.6.12-9.el10.remi', 'GeoIP'))->getSystemPackages(new State(M::mock(PHPInfo::class), M::mock(Filesystem::class)));
        self::assertSame(['GeoIP'], $packages->getPersistent());
        self::assertSame(['GeoIP-devel'], $packages->getVolatile());
    }

    /**
     * @return void
     */
    public function testEnterpriseLinuxWithoutGeoIP()
    {
        $this->expectException(Exception\UnsupportedOS::class);
        $this->expectExceptionMessage('remi-safe');
        self::createDependency(null)->getSystemPackages(new State(M::mock(PHPInfo::class), M::mock(Filesystem::class)));
    }
}
