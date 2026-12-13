<?php

namespace IPE\Test\Dev;

use IPE\Architecture;
use IPE\Dev\HomebrewFormula;
use IPE\Dev\TestEnvironment;
use IPE\Dev\TestEnvironments;
use IPE\Test\Support\TestCase;

final class TestEnvironmentsTest extends TestCase
{
    /**
     * @return void
     */
    public function testEnvironments()
    {
        $operatingSystems = TestEnvironments::getOperatingSystems();
        self::assertSame(array_values(array_unique($operatingSystems)), $operatingSystems);
        $environments = TestEnvironments::getAll();
        $osIndexes = array_map(static function (TestEnvironment $environment) use ($operatingSystems) { return array_search($environment->getOS(), $operatingSystems, true); }, $environments);
        self::assertSame([], array_keys($osIndexes, false, true), 'Unknown operating system');
        $sortedOSIndexes = $osIndexes;
        sort($sortedOSIndexes);
        self::assertSame($sortedOSIndexes, $osIndexes, 'The environments must be sorted by operating system');
        $runners = [];
        $keys = [];
        foreach ($environments as $environment) {
            $os = $environment->getOS();
            foreach ($environment->getArchitectures() as $architecture) {
                if (isset($runners[$os][$architecture])) {
                    self::assertSame($runners[$os][$architecture], $environment->getRunsOn($architecture), "All the environments of {$os} must use the same runner for {$architecture}");
                } else {
                    $runners[$os][$architecture] = $environment->getRunsOn($architecture);
                }
            }
            $keys[] = $os . ' ' . $environment->getName();
        }
        self::assertSame(array_values(array_unique($keys)), $keys);
        self::assertArrayNotHasKey(Architecture::X64, $runners[HomebrewFormula::OS]);
        self::assertSame('macos-latest', $runners[HomebrewFormula::OS][Architecture::ARM64]);
        self::assertSame('ubuntu-latest', $runners['trixie'][Architecture::X64]);
        self::assertSame('ubuntu-24.04-arm', $runners['trixie'][Architecture::ARM64]);
    }

    /**
     * @return void
     */
    public function testArchitectures()
    {
        $withoutARM64 = [];
        foreach (TestEnvironments::getAll() as $environment) {
            $architectures = $environment->getArchitectures();
            self::assertContains($environment->getOS() === HomebrewFormula::OS ? Architecture::ARM64 : Architecture::X64, $architectures, $environment->getName());
            self::assertSame([], array_diff($architectures, [Architecture::X64, Architecture::ARM64]), $environment->getName());
            self::assertSame(array_values(array_unique($architectures)), $architectures, $environment->getName());
            self::assertContains($environment->getDefaultArchitecture(), $architectures, $environment->getName());
            self::assertSame($environment->getOS() === HomebrewFormula::OS ? Architecture::ARM64 : Architecture::X64, $environment->getDefaultArchitecture(), $environment->getName());
            if (!in_array(Architecture::ARM64, $architectures, true)) {
                $withoutARM64[$environment->getOS()] = true;
            }
        }
        self::assertSame(['jessie'], array_keys($withoutARM64));
    }

    /**
     * @return void
     */
    public function testFind()
    {
        $names = array_map(
            static function (TestEnvironment $environment) {
                return $environment->getOS() . ' ' . $environment->getName();
            },
            TestEnvironments::find('8.4', false)
        );
        self::assertContains('trixie php:8.4-cli-trixie', $names);
        self::assertContains('macos php@8.4', $names);
        self::assertNotContains('trixie php:8.4-zts-trixie', $names);
    }

    /**
     * @return void
     */
    public function testArchitecturesToTest()
    {
        $jessie = null;
        $trixie = null;
        $macos = null;
        foreach (TestEnvironments::getAll() as $environment) {
            if ($environment->getOS() === 'jessie') {
                $jessie = $environment;
            } elseif ($environment->getOS() === 'trixie') {
                $trixie = $environment;
            } elseif ($environment->getOS() === HomebrewFormula::OS) {
                $macos = $environment;
            }
        }
        self::assertNotNull($jessie);
        self::assertNotNull($trixie);
        self::assertNotNull($macos);
        self::assertSame([Architecture::X64], TestEnvironments::getArchitecturesToTest($trixie, null));
        self::assertSame([Architecture::ARM64], TestEnvironments::getArchitecturesToTest($macos, null));
        self::assertSame([Architecture::ARM64], TestEnvironments::getArchitecturesToTest($trixie, [Architecture::ARM64]));
        self::assertSame([], TestEnvironments::getArchitecturesToTest($macos, [Architecture::X64]));
        self::assertSame([Architecture::ARM64], TestEnvironments::getArchitecturesToTest($macos, [Architecture::X64, Architecture::ARM64]));
        self::assertSame([Architecture::X64, Architecture::ARM64], TestEnvironments::getArchitecturesToTest($trixie, [Architecture::ARM64, Architecture::X64]));
        self::assertSame([Architecture::X64], TestEnvironments::getArchitecturesToTest($jessie, [Architecture::X64, Architecture::ARM64]));
        self::assertSame([], TestEnvironments::getArchitecturesToTest($jessie, [Architecture::ARM64]));
    }
}
