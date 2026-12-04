<?php

namespace Tests\Feature;

use App\Models\Publish;
use App\Models\Work;
use App\Site\PublishedContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoutesTest extends TestCase
{
    use RefreshDatabase;

    private function publish(array $works, string $id = 'P001', array $clients = []): void
    {
        Publish::create(['id' => $id, 'time' => now(), 'by' => 'test', 'result' => 'Live', 'snapshot' => compact('works', 'clients')]);
        app(PublishedContent::class)->forget();
    }

    private function work(string $slug, array $more = []): array
    {
        return $more + [
            'title' => ucfirst($slug), 'slug' => $slug, 'client' => '', 'year' => '', 'info' => '', 'scope' => [], 'result' => '',
            'cover' => 'assets/figma/banner.webp', 'featured' => false, 'gallery' => [],
        ];
    }

    public function test_the_pages_answer(): void
    {
        $this->publish([$this->work('labinak')]);

        foreach (['/', '/work.html', '/works/labinak.html'] as $url) {
            $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8');
        }
    }

    public function test_the_old_home_address_goes_to_the_front_page(): void
    {
        $this->get('/index.html')->assertStatus(301)->assertRedirect('/');
    }

    public function test_unknown_and_draft_works_are_not_found(): void
    {
        $this->publish([$this->work('labinak')]);
        Work::factory()->create(['slug' => 'secret-draft', 'status' => 'Draft']);

        $this->get('/works/nothing.html')->assertNotFound();
        $this->get('/works/secret-draft.html')->assertNotFound();
        $this->get('/works/labinak')->assertNotFound();
        $this->get('/work.html')->assertDontSee('secret-draft');
    }

    public function test_an_empty_website_still_opens(): void
    {
        $this->get('/')->assertOk();
        $this->get('/work.html')->assertOk();
    }

    public function test_the_home_page_shows_four_featured_works_at_most(): void
    {
        $this->publish(array_map(fn ($n) => $this->work("work-$n", ['featured' => $n !== 2]), range(1, 7)));

        $home = $this->get('/')->getContent();

        foreach ([1, 3, 4, 5] as $n) {
            $this->assertStringContainsString("works/work-$n.html", $home);
        }
        foreach ([2, 6, 7] as $n) {
            $this->assertStringNotContainsString("works/work-$n.html", $home);
        }
    }

    public function test_typed_text_cannot_add_markup(): void
    {
        $evil = '"><script>alert(1)</script>';
        $this->publish(
            [$this->work('evil', ['title' => "*$evil*", 'client' => $evil, 'info' => "$evil\nsecond", 'scope' => [$evil], 'result' => $evil, 'year' => $evil, 'featured' => true])],
            clients: [['name' => $evil, 'logo' => 'assets/clients/orbit.svg']],
        );

        foreach (['/', '/work.html', '/works/evil.html'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('<script>alert(1)', false);
        }
        $this->get('/works/evil.html')->assertSee('<br>second', false);
    }

    public function test_a_new_publish_shows_after_the_cache_is_cleared(): void
    {
        $this->publish([$this->work('first')]);
        $this->get('/work.html')->assertSee('First');

        $this->publish([$this->work('second')], 'P002');

        $this->get('/work.html')->assertSee('Second')->assertDontSee('First');
    }

    public function test_visitors_get_no_cookies(): void
    {
        $this->publish([$this->work('labinak')]);

        $this->assertSame([], $this->get('/')->headers->getCookies());
    }
}
