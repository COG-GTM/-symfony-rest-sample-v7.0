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
use Symfony\Component\Yaml\Yaml;

/**
 * Regression test for PHP2Shell (CVE-2026-109618 / CVE-2026-109619).
 *
 * Verifies that the active PHP runtime and repository configuration target
 * a patched PHP branch (8.2.35+, 8.3.36+, 8.4.27+, or 8.5.12+).
 */
class PhpRuntimeVersionTest extends TestCase
{
    private const PATCHED_MIN_VERSIONS = [
        '8.2' => '8.2.35',
        '8.3' => '8.3.36',
        '8.4' => '8.4.27',
        '8.5' => '8.5.12',
    ];

    public function testRunningPhpVersionIsPatchedForPhp2Shell(): void
    {
        $majorMinor = \PHP_MAJOR_VERSION.'.'.\PHP_MINOR_VERSION;

        $this->assertTrue(
            version_compare(\PHP_VERSION, '8.2.35', '>='),
            \sprintf('PHP %s is EOL or vulnerable to PHP2Shell (CVE-2026-109618 / CVE-2026-109619); upgrade to 8.2.35+, 8.3.36+, 8.4.27+, or 8.5.12+.', \PHP_VERSION)
        );

        if (\array_key_exists($majorMinor, self::PATCHED_MIN_VERSIONS)) {
            $minPatched = self::PATCHED_MIN_VERSIONS[$majorMinor];
            $this->assertTrue(
                version_compare(\PHP_VERSION, $minPatched, '>='),
                \sprintf('PHP %s is vulnerable to PHP2Shell (CVE-2026-109618 / CVE-2026-109619); minimum patched version for %s is %s.', \PHP_VERSION, $majorMinor, $minPatched)
            );
        }
    }

    public function testComposerTargetsSupportedPhpBranch(): void
    {
        $composerPath = \dirname(__DIR__, 2).'/composer.json';
        $raw = file_get_contents($composerPath);
        if (!\is_string($raw)) {
            $this->fail('Unable to read composer.json.');
        }

        $composer = json_decode($raw, true, 512, \JSON_THROW_ON_ERROR);
        if (!\is_array($composer)) {
            $this->fail('composer.json did not decode to an array.');
        }

        $config = \is_array($composer['config'] ?? null) ? $composer['config'] : [];
        $platform = \is_array($config['platform'] ?? null) ? $config['platform'] : [];
        $platformPhp = $platform['php'] ?? null;
        if (!\is_string($platformPhp)) {
            $this->fail('composer.json config.platform.php must be a string.');
        }

        $this->assertTrue(
            version_compare($platformPhp, '8.2.35', '>='),
            \sprintf('composer.json config.platform.php (%s) must be >= 8.2.35.', $platformPhp)
        );

        $require = \is_array($composer['require'] ?? null) ? $composer['require'] : [];
        $requirePhp = $require['php'] ?? null;
        if (!\is_string($requirePhp)) {
            $this->fail('composer.json require.php must be a string.');
        }

        $this->assertDoesNotMatchRegularExpression('/\b(7\.\d|8\.[01])\b/', $requirePhp);
        $this->assertMatchesRegularExpression('/8\.2\.3[5-9]|8\.2\.[4-9]\d|8\.[3-9]/', $requirePhp);
    }

    public function testWorkflowsTargetSupportedPhpBranch(): void
    {
        $rootDir = \dirname(__DIR__, 2);
        $workflowFiles = [
            $rootDir.'/.github/workflows/lint.yaml',
            $rootDir.'/.github/workflows/tests.yaml',
        ];

        foreach ($workflowFiles as $workflowFile) {
            $parsed = Yaml::parseFile($workflowFile);
            if (!\is_array($parsed) || !\is_array($parsed['jobs'] ?? null)) {
                $this->fail(\sprintf('Expected jobs mapping in %s.', basename($workflowFile)));
            }

            $foundPhpMatrix = false;
            foreach ($parsed['jobs'] as $job) {
                if (!\is_array($job)) {
                    continue;
                }

                $strategy = \is_array($job['strategy'] ?? null) ? $job['strategy'] : [];
                $matrix = \is_array($strategy['matrix'] ?? null) ? $strategy['matrix'] : [];
                $versions = $matrix['php-version'] ?? null;
                if (null === $versions) {
                    continue;
                }

                $foundPhpMatrix = true;
                if (!\is_array($versions)) {
                    $this->fail(\sprintf('Expected php-version array in %s.', basename($workflowFile)));
                }

                foreach ($versions as $version) {
                    if (!\is_string($version) && !\is_int($version) && !\is_float($version)) {
                        $this->fail(\sprintf('Unexpected php-version entry in %s.', basename($workflowFile)));
                    }

                    $versionStr = (string) $version;
                    $this->assertTrue(
                        version_compare($versionStr, '8.2', '>='),
                        \sprintf('%s targets vulnerable/EOL PHP %s; must be >= 8.2.', basename($workflowFile), $versionStr)
                    );
                }
            }

            $this->assertTrue($foundPhpMatrix, \sprintf('Expected php-version matrix in %s.', basename($workflowFile)));
        }
    }
}
