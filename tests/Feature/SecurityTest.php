<?php

namespace Tests\Feature;

use App\Models\User;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

/** The Task 11 checklist. Upload checks are in UploadSecurityTest. */
class SecurityTest extends CmsTestCase
{
    private function csp(TestResponse $response): array
    {
        $out = [];
        foreach (array_filter(array_map('trim', explode(';', (string) $response->headers->get('Content-Security-Policy')))) as $rule) {
            [$name, $value] = array_pad(explode(' ', $rule, 2), 2, '');
            $out[$name] = $value;
        }

        return $out;
    }

    private function signOut(): void
    {
        $this->app['auth']->logout();
        $this->app['auth']->forgetGuards();
    }

    public function test_every_answer_carries_the_security_headers(): void
    {
        $pages = ['/', '/work.html', '/works/butter-baby.html', '/index.html', '/privacy.html', '/terms.html', '/nothing-here', '/admin', '/admin/assets/app.js', '/up'];

        foreach ($pages as $url) {
            $response = $this->get($url);
            $response->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY');
            $this->assertNotEmpty($response->headers->get('Referrer-Policy'), $url);
            $this->assertSame("'none'", $this->csp($response)['frame-ancestors'] ?? null, $url);
            $this->assertSame("'none'", $this->csp($response)['object-src'] ?? null, $url);
            $this->assertStringNotContainsString("'unsafe-inline'", $this->csp($response)['script-src'] ?? '', $url);
            $this->assertStringNotContainsString("'unsafe-eval'", $this->csp($response)['script-src'] ?? '', $url);
            $response->assertHeaderMissing('Strict-Transport-Security');
        }
    }

    public function test_https_is_insisted_on_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_cms_answers_are_private_and_not_indexed(): void
    {
        foreach (['/admin', '/admin/api-nothing'] as $url) {
            $response = $this->get($url)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'), $url);
        }
        $this->assertSame("'self'", $this->csp($this->get('/admin'))['script-src']);
        $this->api('getData')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/')->assertHeaderMissing('X-Robots-Tag');
    }

    public function test_the_public_pages_may_run_only_their_own_scripts(): void
    {
        foreach (['/', '/work.html', '/works/butter-baby.html'] as $url) {
            $response = $this->get($url)->assertOk();
            $allowed = explode(' ', $this->csp($response)['script-src']);
            $this->assertContains("'self'", $allowed);
            $inline = 0;
            foreach (HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR)->querySelectorAll('script:not([src])') as $script) {
                $inline++;
                $this->assertContains("'sha256-".base64_encode(hash('sha256', $script->textContent, true))."'", $allowed, $url);
            }
            $this->assertSame(2, $inline);
            $this->assertStringContainsString('https://fonts.googleapis.com', $this->csp($response)['style-src']);
            $this->assertStringContainsString('https://fonts.gstatic.com', $this->csp($response)['font-src']);
        }
    }

    public function test_the_sign_in_page_script_needs_a_one_time_number(): void
    {
        $this->signOut();
        $nonces = [];
        foreach ([$this->get('/admin/login'), $this->get('/admin/login'), $this->post('/admin/login', ['username' => 'x', 'password' => 'y'])] as $response) {
            $this->assertSame(1, preg_match("/^'nonce-([A-Za-z0-9]{20,})'$/", $this->csp($response)['script-src'], $m));
            $response->assertSee('<script nonce="'.$m[1].'">', false);
            $this->assertSame("'self'", $this->csp($response)['form-action']);
            $nonces[] = $m[1];
        }
        $this->assertCount(3, array_unique($nonces));
    }

    public function test_every_cms_address_needs_a_signed_in_user(): void
    {
        $this->signOut();
        $open = ['admin/login'];
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'admin') || in_array($route->uri(), $open, true)) {
                continue;
            }
            $checked++;
            $this->assertContains('auth', $route->gatherMiddleware(), $route->uri());
            $url = '/'.strtr($route->uri(), ['{action}' => 'getData', '{file}' => 'app.js', '{id}' => '0123456789abcdef']);
            $response = $this->call($route->methods()[0], $url);
            $this->assertContains($response->status(), [302, 401], $url);
        }

        $this->assertSame(6, $checked, 'a CMS address was added or removed: check it needs sign-in');
    }

    public function test_only_the_expected_addresses_exist(): void
    {
        $all = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => implode('|', array_diff($r->methods(), ['HEAD', 'OPTIONS'])).' '.$r->uri())->sort()->values()->all();

        $this->assertEqualsCanonicalizing([
            'GET /', 'GET work.html', 'GET works/{slug}.html', 'GET privacy.html', 'GET terms.html', 'GET index.html', 'GET up',
            'GET admin/login', 'POST admin/login', 'GET admin', 'POST admin/api/uploadVideo', 'POST admin/api/{action}', 'GET admin/assets/{file}', 'GET admin/img/{id}', 'POST admin/logout',
        ], $all);
    }

    public function test_changing_anything_needs_the_form_token(): void
    {
        $this->app['env'] = 'production'; // tests normally skip this check

        $this->api('addScope', 'Sneaky')->assertStatus(419)->assertJsonStructure(['error']);
        $this->withHeaders(['Sec-Fetch-Site' => 'cross-site', 'Origin' => 'https://evil.example'])->api('addScope', 'Sneaky')->assertStatus(419);
        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertAuthenticated();
        $this->assertDatabaseMissing('scopes', ['name' => 'Sneaky']);

        $this->flushHeaders();
        $this->withSession(['_token' => 'right-token'])->withHeaders(['X-CSRF-TOKEN' => 'right-token'])->api('addScope', 'Welcome')->assertOk();

        $this->flushHeaders();
        $this->signOut();
        User::factory()->create(['username' => 'eve', 'password' => 'a test passphrase 42']);
        $this->post('/admin/login', ['username' => 'eve', 'password' => 'a test passphrase 42'])->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_failed_sign_ins_are_logged_without_what_was_typed(): void
    {
        $this->signOut();
        Log::spy();

        $this->post('/admin/login', ['username' => 'secret-looking-name', 'password' => 'secret-looking-pass'])->assertStatus(401);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => str_contains($message, 'sign-in refused')
            && ! str_contains(json_encode($context), 'secret-looking') && isset($context['address']));
    }

    public function test_errors_show_no_details(): void
    {
        config(['app.debug' => false]);
        Route::get('/boom', fn () => throw new \RuntimeException('database password is hunter2'));

        $this->get('/boom')->assertStatus(500)->assertDontSee('hunter2')->assertDontSee('RuntimeException');
    }

    public function test_the_web_server_hides_dot_files_and_serves_only_public(): void
    {
        $rules = File::get(public_path('.htaccess'));

        $this->assertStringContainsString('RewriteRule (^|/)\.(?!well-known/) - [F]', $rules);
        $this->assertStringContainsString('X-Content-Type-Options', $rules);
        foreach (['.env', 'vendor', 'storage', 'composer.json'] as $private) {
            $this->assertFileDoesNotExist(public_path($private));
        }
    }

    public function test_no_hand_written_sql_and_only_escaped_html(): void
    {
        foreach (File::allFiles(app_path()) as $file) {
            $this->assertDoesNotMatchRegularExpression('/DB::raw|DB::statement|DB::unprepared|(where|select|orderBy|having)Raw\(/', $file->getContents(), $file->getFilename());
        }
        $unescaped = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            preg_match_all('/\{!!\s*(.*?)\s*!!\}/s', $file->getContents(), $found);
            $unescaped = array_merge($unescaped, $found[1]);
        }
        foreach ($unescaped as $expression) {
            $this->assertMatchesRegularExpression('/^(Text::(marked|lines)\(|implode\(.*fn \(\$name\) => e\()/', $expression);
        }
    }

    public function test_the_database_user_has_only_what_the_app_needs(): void
    {
        $grants = collect(DB::select('SHOW GRANTS'))->map(fn ($row) => array_values((array) $row)[0]);

        foreach ($grants as $grant) {
            if (str_contains($grant, 'ON *.*')) {
                $this->assertStringStartsWith('GRANT USAGE ON', $grant);

                continue;
            }
            $this->assertMatchesRegularExpression('/ON `upandabove(_test)?`\.\*/', $grant);
            $this->assertDoesNotMatchRegularExpression('/ALL PRIVILEGES|GRANT OPTION/', $grant);
        }
    }
}
