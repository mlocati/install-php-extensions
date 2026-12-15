<?php

namespace IPE\Test\SystemDependencies;

use IPE\Installer\State;
use IPE\Option\Values;
use IPE\OS;
use IPE\PHPInfo;
use IPE\SystemDependencies\libgraphicsmagick;
use IPE\Test\Support\TestCase;
use Mockery as M;

final class LibgraphicsmagickTest extends TestCase
{
    /**
     * @return list<array{string, bool}>
     */
    public static function provideDebianPackageNames()
    {
        return [
            ['libgraphicsmagick3', true],
            ['libgraphicsmagick-q16-3', true],
            ['libgraphicsmagick-q16-3t64', true],
            ['libgraphicsmagick1-dev', false],
            ['libgraphicsmagick++-q16-12t64', false],
            ['libgraphics-magick-perl', false],
        ];
    }

    /**
     * @dataProvider provideDebianPackageNames
     *
     * @param string $packageName
     * @param bool $persistent
     *
     * @return void
     */
    public function testDebianPersistentPackages($packageName, $persistent)
    {
        $packages = (new libgraphicsmagick(M::mock(PHPInfo::class), M::mock(OS\Debian::class), new Values()))->getSystemPackages(M::mock(State::class));
        $matches = false;
        foreach ($packages->getPersistent() as $regex) {
            if (preg_match("/{$regex}/", $packageName)) {
                $matches = true;
            }
        }
        self::assertSame($persistent, $matches);
    }
}
