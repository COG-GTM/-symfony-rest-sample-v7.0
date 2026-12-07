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

use PHPUnit\Framework\TestCase;

/**
 * Guards yarn.lock against vulnerable versions of frontend build dependencies.
 */
class YarnLockTest extends TestCase
{
    /**
     * node-tar path traversal (CVE-2026-140238) is fixed in tar 8.0.0.
     */
    public function testTarIsNotVulnerable(): void
    {
        foreach ($this->getLockedVersions('tar') as $version) {
            $this->assertTrue(
                version_compare($version, '8.0.0', '>='),
                \sprintf('yarn.lock pins tar %s, which is vulnerable to CVE-2026-140238 (fixed in 8.0.0).', $version)
            );
        }
    }

    /**
     * @return string[]
     */
    private function getLockedVersions(string $package): array
    {
        $lockFile = \dirname(__DIR__, 2).'/yarn.lock';
        $this->assertFileExists($lockFile);

        $contents = str_replace("\r\n", "\n", file_get_contents($lockFile));
        preg_match_all('/^("?[^\s#][^\n]*):\n(?:  [^\n]*\n)*?  version "([^"]+)"/m', $contents, $entries, \PREG_SET_ORDER);
        $this->assertNotEmpty($entries, 'No package entries could be parsed from yarn.lock.');

        $versions = [];
        foreach ($entries as [, $header, $version]) {
            if (preg_match(\sprintf('/^"?%s@/', preg_quote($package, '/')), $header)) {
                $versions[] = $version;
            }
        }

        return $versions;
    }
}
