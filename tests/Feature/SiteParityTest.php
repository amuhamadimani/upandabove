<?php

namespace Tests\Feature;

use App\Models\Publish;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Each page, rendered from the content the old static site was built from, must have the same
 * document as the old page. Spacing between tags, attribute order and comments don't count.
 * (Needs PHP 8.4+ for the HTML5 parser; the app itself runs on 8.3.)
 */
class SiteParityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Publish::create([
            'id' => 'P001', 'time' => now(), 'by' => 'test', 'result' => 'Live',
            'snapshot' => json_decode(file_get_contents(base_path('tests/fixtures/site-content.json')), true),
        ]);
    }

    public static function pages(): array
    {
        $content = json_decode(file_get_contents(__DIR__.'/../fixtures/site-content.json'), true);
        $pages = ['home' => ['/', 'index.html'], 'works' => ['/work.html', 'work.html']];
        foreach ($content['works'] as $work) {
            $pages[$work['slug']] = ["/works/{$work['slug']}.html", "works/{$work['slug']}.html"];
        }

        return $pages;
    }

    #[DataProvider('pages')]
    public function test_page_matches_the_old_site(string $url, string $fixture): void
    {
        $page = $this->get($url)->assertOk()->getContent();

        $this->assertSame(
            $this->outline(file_get_contents(base_path("tests/fixtures/site/$fixture"))),
            $this->outline($page),
        );
    }

    /** One line per element or text, indented by depth. */
    private function outline(string $html): string
    {
        $lines = [];
        $walk = function (Node $node, int $depth) use (&$walk, &$lines): void {
            if ($node instanceof Text) {
                $text = trim(preg_replace('/[ \t\r\n]+/', ' ', $node->data));
                if ($text !== '') {
                    $lines[] = str_repeat(' ', $depth).$text;
                }

                return;
            }
            if (! $node instanceof Element) {
                return;
            }
            $attributes = [];
            foreach ($node->attributes as $attribute) {
                $attributes[$attribute->name] = $attribute->name.'="'.trim(preg_replace('/\s+/', ' ', $attribute->value)).'"';
            }
            ksort($attributes);
            $lines[] = str_repeat(' ', $depth).'<'.$node->localName.($attributes ? ' '.implode(' ', $attributes) : '').'>';
            foreach ($node->childNodes as $child) {
                $walk($child, $depth + 1);
            }
        };
        $walk(HTMLDocument::createFromString($html, LIBXML_NOERROR)->documentElement, 0);

        return implode("\n", $lines);
    }
}
