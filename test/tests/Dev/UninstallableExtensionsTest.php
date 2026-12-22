<?php

namespace IPE\Test\Dev;

use IPE\Dev\TestEnvironments;
use IPE\Dev\UninstallableExtensions;
use IPE\Extension;
use IPE\Test\Support\TestCase;

final class UninstallableExtensionsTest extends TestCase
{
    /**
     * @return void
     */
    public function testKnownExtensionsAndOperatingSystems()
    {
        $handles = array_map(
            static function ($class) {
                return $class::getHandle();
            },
            \IPE\createApp()->make(Extension\Registry::class)->getExtensionClasses()
        );
        foreach (UninstallableExtensions::getAll() as $handle => $operatingSystems) {
            self::assertContains($handle, $handles);
            self::assertSame([], array_diff($operatingSystems, TestEnvironments::getOperatingSystems()));
        }
    }

    /**
     * @return void
     */
    public function testIsUninstallable()
    {
        self::assertTrue(UninstallableExtensions::isUninstallable('geoip', 'almalinux9-dnf'));
        self::assertFalse(UninstallableExtensions::isUninstallable('geoip', 'almalinux9-remi'));
        self::assertFalse(UninstallableExtensions::isUninstallable('redis', 'almalinux9-dnf'));
    }
}
