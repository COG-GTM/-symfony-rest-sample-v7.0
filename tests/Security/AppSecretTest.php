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
        $secrets = [];

        foreach ([1, 2] as $run) {
            $dir = sys_get_temp_dir().'/app_secret_test_'.bin2hex(random_bytes(8));
            mkdir($dir);

            try {
                $this->runEnvLocalAutoScripts($dir);
                $this->assertFileExists($dir.'/.env.local', 'composer install must create .env.local with a generated APP_SECRET.');

                $vars = (new Dotenv())->parse((string) file_get_contents($dir.'/.env.local'));
                $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $vars['APP_SECRET'] ?? '');
                $secrets[] = $vars['APP_SECRET'];

                file_put_contents($dir.'/.env.local', "APP_SECRET=kept\n");
                $this->runEnvLocalAutoScripts($dir);
                $this->assertSame("APP_SECRET=kept\n", file_get_contents($dir.'/.env.local'), 'An existing .env.local must not be overwritten.');
            } finally {
                @unlink($dir.'/.env.local');
                rmdir($dir);
            }
        }

        $this->assertNotSame($secrets[0], $secrets[1]);
    }

    private function runEnvLocalAutoScripts(string $cwd): void
    {
        /** @var array{scripts: array{auto-scripts: array<string, string>}} $composer */
        $composer = json_decode((string) file_get_contents(self::PROJECT_DIR.'/composer.json'), true, flags: \JSON_THROW_ON_ERROR);

        foreach ($composer['scripts']['auto-scripts'] as $script => $type) {
            if ('php-script' !== $type || !str_contains($script, '.env.local')) {
                continue;
            }

            $this->assertSame(1, preg_match('/^-r "(.*)"$/s', $script, $matches));
            $process = proc_open([\PHP_BINARY, '-r', $matches[1]], [], $pipes, $cwd);
            $this->assertIsResource($process);
            $this->assertSame(0, proc_close($process));
        }
    }
}
