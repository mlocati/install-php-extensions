<?php

namespace IPE\Dev;

use IPE\Extensions;

/**
 * The extensions that can't be installed in some test environments because of their repositories: the CI doesn't test them there.
 * They can't use DeclaresUnsupportedEnvironments: the same operating systems provide what they need once other repositories are enabled.
 *
 * @internal
 */
final class UninstallableExtensions
{
    /**
     * @return array<non-empty-string, non-empty-list<non-empty-string>> the keys are the handles of the extensions, the values are the operating systems of the test environments
     */
    public static function getAll()
    {
        return [
            // Enterprise Linux 9+ provides GeoIP only in the repositories of Remi
            Extensions\geoip::HANDLE => ['almalinux9-dnf', 'almalinux10-dnf'],
            // Enterprise Linux provides vips only in the repositories of Remi
            Extensions\vips::HANDLE => ['almalinux8-dnf', 'almalinux9-dnf', 'almalinux10-dnf'],
            Extensions\vips_xenforo::HANDLE => ['almalinux8-dnf', 'almalinux9-dnf', 'almalinux10-dnf'],
        ];
    }

    /**
     * @param string $handle
     * @param string $os
     *
     * @return bool
     */
    public static function isUninstallable($handle, $os)
    {
        $all = self::getAll();

        return isset($all[$handle]) && in_array($os, $all[$handle], true);
    }
}
