<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The CMS page and its files. Run `npm run build` first. */
class CmsShellTest extends TestCase
{
    use RefreshDatabase;

    public static function files(): array
    {
        return [
            ['app.js', 'text/javascript'], ['icons.js', 'text/javascript'],
            ['cms.css', 'text/css'], ['Satoshi-Variable.woff2', 'font/woff2'],
            ['parvis-logo.svg', 'image/svg+xml'],
        ];
    }

    public function test_the_page_loads_the_screens_and_carries_the_form_token(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertOk()
            ->assertSee('<meta name="csrf-token" content="', false)
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('href="/admin/assets/cms.css"', false)
            ->assertSee('<script src="/admin/assets/icons.js"></script>', false)
            ->assertSee('<script src="/admin/assets/app.js"></script>', false)
            ->assertSee('Loading the CMS…');
    }

    #[DataProvider('files')]
    public function test_its_files_need_a_signed_in_user(string $file, string $type): void
    {
        $this->get("/admin/assets/$file")->assertRedirect('/admin/login');

        $response = $this->actingAs(User::factory()->create())->get("/admin/assets/$file")->assertOk();
        $this->assertStringStartsWith($type, $response->headers->get('Content-Type'));
    }

    public function test_no_other_file_can_be_fetched(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['..%2F..%2F.env', 'App.html', 'nothing.js'] as $file) {
            $this->get("/admin/assets/$file")->assertNotFound();
        }
    }

    public function test_the_rail_shows_the_logo(): void
    {
        $app = File::get(resource_path('cms/dist/app.js'));

        $this->assertStringContainsString('<img src="/admin/assets/parvis-logo.svg" alt=""', $app);
        $this->assertStringNotContainsString('>U+A<', $app);
        $this->assertFileEquals(resource_path('cms/images/parvis-logo.svg'), resource_path('cms/dist/parvis-logo.svg'));
    }

    public function test_both_cms_pages_show_the_bare_logo_in_the_browser_tab(): void
    {
        $login = $this->get('/admin/login')->assertOk();
        $cms = $this->actingAs(User::factory()->create())->get('/admin')->assertOk();

        $icon = '<link rel="icon" href="/assets/cms-favicon.png" sizes="128x128" type="image/png">';
        foreach ([$login, $cms] as $page) {
            $page->assertSee($icon, false)->assertDontSee('cms-favicon.svg');
        }
        // In public/, not behind sign-in: the sign-in page needs it too.
        $png = imagecreatefrompng(public_path('assets/cms-favicon.png'));
        $this->assertSame([128, 128], [imagesx($png), imagesy($png)]);
        // Only the logo: nothing behind it. (GD counts see-through from 0, solid, to 127, clear.)
        $clear = fn (int $x, int $y) => (imagecolorat($png, $x, $y) >> 24) & 0x7F;
        foreach ([[0, 0], [127, 0], [0, 127], [127, 127], [10, 10]] as [$x, $y]) {
            $this->assertSame(127, $clear($x, $y), "$x,$y has something behind the logo");
        }
        $solid = 0;
        for ($x = 0; $x < 128; $x++) {
            for ($y = 0; $y < 128; $y++) {
                $solid += $clear($x, $y) === 0 ? 1 : 0;
            }
        }
        $this->assertGreaterThan(128 * 128 / 10, $solid, 'the logo itself is missing');
    }

    public function test_the_screens_talk_to_the_new_addresses(): void
    {
        $app = File::get(resource_path('cms/dist/app.js'));

        foreach (['`/admin/api/${fn}`', "'X-CSRF-TOKEN'", '`/admin/img/${v}', 'action="/admin/logout"', 'name="_token"'] as $part) {
            $this->assertStringContainsString($part, $app);
        }
        foreach (['`/api/', '`/img/', 'href="/logout"'] as $old) {
            $this->assertStringNotContainsString($old, $app);
        }
        $this->assertStringContainsString('url(/admin/assets/Satoshi-Variable.woff2)', File::get(resource_path('cms/dist/cms.css')));
        $this->assertStringNotContainsString('2 minutes', $app);
        $this->assertStringContainsString('in a few seconds', $app);
        $this->assertDirectoryDoesNotExist(public_path('admin')); // it would shadow the /admin address on Apache
    }
}
