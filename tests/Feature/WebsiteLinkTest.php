<?php

namespace Tests\Feature;

use App\Models\Change;
use App\Models\Work;
use PHPUnit\Framework\Attributes\DataProvider;

/** A work's optional button to the client's website. */
class WebsiteLinkTest extends CmsTestCase
{
    private function save(array $changes): array
    {
        $data = $this->ok('getData');
        $gallery = collect($data['gallery'])->where('work_id', 'W001')->values()->all(); // sent back, as the screens do

        return $this->ok('saveWork', $this->asInput($this->work($data, 'W001'), $changes + compact('gallery')))['data'];
    }

    public function test_a_link_is_kept_and_written_in_full(): void
    {
        $data = $this->save(['link_url' => ' www.example.com:8080/shop?a=1 ', 'link_label' => 'See the shop']);

        $work = $this->work($data, 'W001');
        $this->assertSame(['https://www.example.com:8080/shop?a=1', 'See the shop'], [$work['link_url'], $work['link_label']]);
        $this->assertSame('Website link, Button text changed', Change::latest('id')->first()->detail);
    }

    public static function badLinks(): array
    {
        return [
            ['javascript:alert(1)'], ['data:text/html,<script>'], ['ftp://example.com'], ['https://'], ['//example.com'],
            ['not a link'], ['https://localhost'], ['https://example.com/"onclick="x'], ['https://example.com/'.str_repeat('a', 300)],
        ];
    }

    #[DataProvider('badLinks')]
    public function test_anything_but_a_web_address_is_refused(string $link): void
    {
        $work = $this->work($this->ok('getData'), 'W001');

        $this->refused('/website link|longer than/i', 'saveWork', $this->asInput($work, ['link_url' => $link]));

        $this->assertSame('', Work::find('W001')->link_url);
    }

    public function test_the_button_text_stays_short(): void
    {
        $work = $this->work($this->ok('getData'), 'W001');

        $this->refused('/button text/i', 'saveWork', $this->asInput($work, ['link_url' => 'example.com', 'link_label' => str_repeat('a', 41)]));
    }

    public function test_the_work_page_shows_the_button_only_when_there_is_a_link(): void
    {
        $slug = Work::find('W001')->slug;
        $this->save(['link_url' => 'https://example.com', 'link_label' => '']);
        $this->travel(1)->seconds();
        $this->ok('publish');

        $this->get("/works/$slug.html")->assertOk()
            ->assertSee('<a href="https://example.com" class="detail-link link-draw hit" target="_blank" rel="noopener noreferrer">Visit website <svg', false);

        $this->travel(1)->seconds();
        $this->save(['link_url' => '']);
        $this->travel(1)->seconds();
        $this->ok('publish');

        $this->get("/works/$slug.html")->assertOk()->assertDontSee('detail-link', false);
    }
}
