<?php

namespace Tests\Feature;

use Tests\TestCase;

/** What the settings come out as on a server that only says APP_ENV=production. */
class ProductionConfigTest extends TestCase
{
    /** Loads a config file as if the environment were production and nothing else were set. */
    private function productionConfig(string $file, array $set = []): array
    {
        $names = ['APP_ENV', 'APP_DEBUG', 'SESSION_SECURE_COOKIE', 'SESSION_HTTP_ONLY', 'SESSION_SAME_SITE', 'TRUSTED_PROXIES'];
        $saved = [];
        foreach ($names as $name) {
            $saved[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null, getenv($name)];
            unset($_ENV[$name], $_SERVER[$name]);
            putenv($name);
        }
        foreach (['APP_ENV' => 'production'] + $set as $name => $value) {
            $_ENV[$name] = $_SERVER[$name] = $value;
        }

        try {
            return require config_path("$file.php");
        } finally {
            foreach ($saved as $name => [$env, $server, $process]) {
                unset($_ENV[$name], $_SERVER[$name]);
                if ($env !== null) {
                    $_ENV[$name] = $env;
                }
                if ($server !== null) {
                    $_SERVER[$name] = $server;
                }
                putenv($process === false ? $name : "$name=$process");
            }
        }
    }

    public function test_debug_pages_are_off(): void
    {
        $this->assertFalse($this->productionConfig('app')['debug']);
    }

    public function test_the_session_cookie_is_secure_http_only_and_lax(): void
    {
        $session = $this->productionConfig('session');

        $this->assertTrue($session['secure']);
        $this->assertTrue($session['http_only']);
        $this->assertSame('lax', $session['same_site']);
    }

    public function test_a_web_server_in_front_is_trusted_only_when_the_server_says_so(): void
    {
        $this->assertNull($this->productionConfig('trustedproxy')['proxies']);
        $this->assertSame('*', $this->productionConfig('trustedproxy', ['TRUSTED_PROXIES' => '*'])['proxies']);
    }
}
