<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The privacy policy and the terms: fixed pages the footer links to. */
class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    public static function pages(): array
    {
        return ['privacy' => ['/privacy.html', 'Privacy policy'], 'terms' => ['/terms.html', 'Terms and conditions']];
    }

    #[DataProvider('pages')]
    public function test_the_page_reads_as_an_article_with_a_way_back(string $url, string $title): void
    {
        // Nothing has been published yet: these pages don't depend on the CMS.
        $page = $this->get($url)->assertOk()
            ->assertSee("<title>$title — Up+Above</title>", false)
            ->assertSee('<article class="legal">', false)
            ->assertSee('<a href="index.html" class="detail-back link-draw">', false)
            ->assertSee($title)
            ->assertSee('Sample text'); // so unfinished wording can't be mistaken for the real one

        $page->assertDontSee('aria-current="page"', false); // "Works" is not the page being read
        $this->assertSame([], $page->headers->getCookies());
    }
}
