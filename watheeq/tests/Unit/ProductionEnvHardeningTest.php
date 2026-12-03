<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * CT-14 — the production template must ship the hardened defaults, so a deploy
 * cannot inherit a debug-mode session cookie that travels over plain HTTP.
 */
class ProductionEnvHardeningTest extends TestCase
{
    /** @var array<string,string> */
    private array $env = [];

    protected function setUp(): void
    {
        parent::setUp();

        $path = base_path('.env.production.example');
        $this->assertFileExists($path, 'The production env template must be versioned.');

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $this->env[trim($k)] = trim($v);
        }
    }

    public function test_debug_is_off_and_timezone_is_amman(): void
    {
        $this->assertSame('false', $this->env['APP_DEBUG'] ?? null);
        $this->assertSame('Asia/Amman', $this->env['APP_TIMEZONE'] ?? null);
        $this->assertSame('production', $this->env['APP_ENV'] ?? null);
    }

    public function test_session_cookie_is_secure_and_encrypted(): void
    {
        $this->assertSame('true', $this->env['SESSION_SECURE_COOKIE'] ?? null);
        $this->assertSame('true', $this->env['SESSION_ENCRYPT'] ?? null);
        $this->assertSame('lax', strtolower($this->env['SESSION_SAME_SITE'] ?? ''));
    }

    public function test_jod_uses_three_decimals(): void
    {
        $this->assertSame('3', $this->env['APP_CURRENCY_DECIMALS'] ?? null);
    }

    public function test_the_live_production_file_is_hardened_too_when_present(): void
    {
        $live = base_path('.env.production');
        if (!is_file($live)) {
            $this->markTestSkipped('No deployed .env.production in this checkout.');
        }

        $contents = (string) file_get_contents($live);
        $this->assertMatchesRegularExpression('/^SESSION_SECURE_COOKIE=true$/m', $contents);
        $this->assertMatchesRegularExpression('/^SESSION_ENCRYPT=true$/m', $contents);
        $this->assertMatchesRegularExpression('/^APP_DEBUG=false$/m', $contents);
    }
}
