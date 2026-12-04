<?php

namespace Tests\Feature;

use App\Models\Publish;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** The built CSS, JS and pictures against those of the old static site. Run `npm run build` first. */
class AssetParityTest extends TestCase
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

    private function old(string $path): string
    {
        return base_path("tests/fixtures/site/$path");
    }

    public function test_both_scripts_are_built_and_play_the_videos(): void
    {
        // They differ from the old site's since videos can be uploaded.
        foreach (['home.js', 'work.js'] as $script) {
            $this->assertStringContainsString('video[data-loop]', File::get(public_path("dist/$script")), $script);
        }
    }

    public function test_the_pictures_video_and_icons_are_the_same(): void
    {
        $files = File::allFiles($this->old('assets'));
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $this->assertFileEquals($file->getPathname(), public_path('assets/'.$file->getRelativePathname()));
        }
        $this->assertFileEquals($this->old('favicon.ico'), public_path('favicon.ico'));
    }

    public function test_each_service_and_sub_service_has_its_own_small_picture(): void
    {
        preg_match_all('#data-(?:svc data-)?img="([^"]+)"#', $this->get('/')->getContent(), $m);

        $this->assertCount(16, array_unique($m[1])); // 3 services and their 13 sub-services
        foreach ($m[1] as $picture) {
            $this->assertFileExists(public_path($picture));
            $this->assertStringEndsWith('.webp', $picture);
            $this->assertLessThan(200 * 1024, filesize(public_path($picture)), $picture);
        }
    }

    public function test_the_two_pictures_in_the_about_text_match_their_words(): void
    {
        preg_match_all('#<img src="([^"]+)"[^>]*class="home-pill"#', $this->get('/')->getContent(), $m);

        // The brain beside "brain+butter", the rising steps beside "upscale".
        $this->assertSame(['assets/about/brain.webp', 'assets/about/upscale.webp'], $m[1]);
        foreach ($m[1] as $picture) {
            $this->assertFileExists(public_path($picture));
            $this->assertLessThan(50 * 1024, filesize(public_path($picture)), $picture);
        }
    }

    public function test_no_css_class_went_missing(): void
    {
        // A class in a selector: a dot, then a name in which punctuation is escaped.
        $classes = function (string $file): array {
            preg_match_all('/\.(-?(?:[_a-zA-Z]|\\\\.)(?:[-_a-zA-Z0-9]|\\\\(?:[0-9a-f]{1,6} ?|.))*)/', preg_replace('/url\([^)]*\)|"[^"]*"/', '', File::get($file)), $m);

            return array_values(array_unique($m[1]));
        };
        $old = $classes($this->old('dist/tailwind.css'));
        $this->assertGreaterThan(100, count($old));

        // Left out on purpose: only the paragraph under "All works" used the first two, and the client had
        // it removed. The third was the video's old fixed height; it now keeps a shape instead.
        $removed = ['work-lede', 'max-w-\\[34ch\\]', 'h-\\[clamp\\(260px\\,41\\.667vw\\,800px\\)\\]'];

        $this->assertSame([], array_values(array_diff($old, $classes(public_path('dist/tailwind.css')), $removed)));
    }
}
