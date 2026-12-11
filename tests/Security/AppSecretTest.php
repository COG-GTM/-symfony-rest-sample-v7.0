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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;

/**
 * kernel.secret signs fragment URLs, CSRF tokens and login links, so its value
 * must never be committed: each installation gets its own random secret.
 */
final class AppSecretTest extends TestCase
{
    private const PROJECT_DIR = __DIR__.'/../..';

    #[DataProvider('getCommittedEnvFiles')]
    public function testCommittedEnvFileDoesNotDefineAppSecret(string $file): void
    {
        $path = self::PROJECT_DIR.'/'.$file;
        if (!is_file($path)) {
            $this->addToAssertionCount(1);

            return;
        }

        $vars = (new Dotenv())->parse((string) file_get_contents($path), $path);

        $this->assertSame('', $vars['APP_SECRET'] ?? '', \sprintf('%s must not commit a value for APP_SECRET.', $file));
    }

    public static function getCommittedEnvFiles(): \Generator
    {
        yield ['.env'];
        yield ['.env.dev'];
        yield ['.env.prod'];
        yield ['.env.local.demo'];
    }

    public function testComposerInstallGeneratesAUniqueAppSecret(): void
    {
        $first = $this->runEnvLocalAutoScripts(null);
        $second = $this->runEnvLocalAutoScripts(null);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first['APP_SECRET'] ?? '');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $second['APP_SECRET'] ?? '');
        $this->assertNotSame($first['APP_SECRET'], $second['APP_SECRET']);
    }

    public function testComposerInstallAddsAppSecretToExistingEnvLocal(): void
    {
        $vars = $this->runEnvLocalAutoScripts('DATABASE_URL=sqlite:///local.db');

        $this->assertSame('sqlite:///local.db', $vars['DATABASE_URL'] ?? null);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $vars['APP_SECRET'] ?? '');
    }

    #[DataProvider('getEnvLocalWithCustomAppSecret')]
    public function testComposerInstallKeepsACustomAppSecret(string $envLocal, string $secret = 'kept'): void
    {
        $vars = $this->runEnvLocalAutoScripts($envLocal);

        $this->assertSame($secret, $vars['APP_SECRET'] ?? null);
    }

    public static function getEnvLocalWithCustomAppSecret(): \Generator
    {
        yield ["APP_SECRET=kept\n"];
        yield ["export APP_SECRET=kept\n"];
        yield ["APP_SECRET='kept'\r\n"];
        yield ["APP_SECRET='not-a-secret--but-custom'\n", 'not-a-secret--but-custom'];
    }

    #[DataProvider('getEnvLocalWithoutUsableAppSecret')]
    public function testComposerInstallReplacesAMissingOrPublicAppSecret(string $envLocal): void
    {
        $vars = $this->runEnvLocalAutoScripts($envLocal);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $vars['APP_SECRET'] ?? '');
    }

    public static function getEnvLocalWithoutUsableAppSecret(): \Generator
    {
        yield ["APP_SECRET=not-a-secret--read-the-doc!\n"];
        yield ["APP_SECRET='not-a-secret--read-the-doc!'\n"];
        yield ["APP_SECRET=\"\"\n"];
        yield ["APP_SECRET=\r\n"];
    }

    /**
     * Runs the composer auto-scripts that manage .env.local in an empty directory
     * and returns the variables of the resulting .env.local.
     *
     * @return array<string, string>
     */
    private function runEnvLocalAutoScripts(?string $existingEnvLocal): array
    {
        /** @var array{scripts: array{auto-scripts: array<string, string>}} $composer */
        $composer = json_decode((string) file_get_contents(self::PROJECT_DIR.'/composer.json'), true, flags: \JSON_THROW_ON_ERROR);

        $dir = sys_get_temp_dir().'/app_secret_test_'.bin2hex(random_bytes(8));
        mkdir($dir);

        try {
            if (null !== $existingEnvLocal) {
                file_put_contents($dir.'/.env.local', $existingEnvLocal);
            }

            foreach ($composer['scripts']['auto-scripts'] as $script => $type) {
                if ('php-script' !== $type || !str_contains($script, '.env.local')) {
                    continue;
                }

                $this->assertSame(1, preg_match('/^-r "(.*)"$/s', $script, $matches));
                $process = proc_open([\PHP_BINARY, '-r', $matches[1]], [], $pipes, $dir);
                $this->assertIsResource($process);
                $this->assertSame(0, proc_close($process));
            }

            $this->assertFileExists($dir.'/.env.local', 'composer install must create .env.local with a generated APP_SECRET.');

            return (new Dotenv())->parse((string) file_get_contents($dir.'/.env.local'));
        } finally {
            @unlink($dir.'/.env.local');
            rmdir($dir);
        }
    }
}
