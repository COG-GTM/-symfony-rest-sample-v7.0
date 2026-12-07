<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Security;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

/**
 * Guards yarn.lock against resolving a "ws" release affected by
 * CVE-2026-140009 (memory exhaustion).
 */
class YarnLockWsVersionTest extends TestCase
{
    private const FIRST_FIXED_VERSION_BY_MAJOR = [
        8 => '8.23.0',
        7 => '7.5.14',
        6 => '6.2.7',
        5 => '5.2.8',
    ];

    public function testYarnLockResolvesOnlyPatchedWsVersions(): void
    {
        $lockFile = \dirname(__DIR__, 2).'/yarn.lock';
        $this->assertFileExists($lockFile);

        preg_match_all('/^"?ws@[^\r\n]*:\r?\n\s+version "([^"]+)"/m', (string) file_get_contents($lockFile), $matches);
        $this->assertNotEmpty($matches[1], 'No "ws" entry found in yarn.lock.');

        foreach ($matches[1] as $version) {
            $this->assertWsVersionIsPatched($version);
        }
    }

    /**
     * @dataProvider getVulnerableVersions
     */
    public function testVulnerableVersionsAreRejected(string $version): void
    {
        $this->expectException(AssertionFailedError::class);

        $this->assertWsVersionIsPatched($version);
    }

    /**
     * @return iterable<array{string}>
     */
    public function getVulnerableVersions(): iterable
    {
        yield ['7.4.6'];
        yield ['7.5.13'];
        yield ['8.22.0'];
        yield ['6.2.6'];
        yield ['5.2.7'];
        yield ['4.1.0'];
    }

    private function assertWsVersionIsPatched(string $version): void
    {
        $major = (int) $version;
        $fixed = self::FIRST_FIXED_VERSION_BY_MAJOR[$major] ?? null;

        $this->assertTrue(
            null === $fixed ? $major > 8 : version_compare($version, $fixed, '>='),
            \sprintf('yarn.lock resolves ws@%s, which is affected by CVE-2026-140009 (fixed in %s).', $version, $fixed ?? '5.2.8+')
        );
    }
}
