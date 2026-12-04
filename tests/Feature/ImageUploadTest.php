<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;

class ImageUploadTest extends CmsTestCase
{
    private const FIVE_MB = 5 * 1024 * 1024;

    public function test_a_work_picture_may_be_an_svg_and_reaches_the_website_sandboxed(): void
    {
        $id = $this->upload('work', 'drawing.svg', 'image/svg+xml', base64_encode(self::SVG));

        Storage::disk('media')->assertExists("$id.svg");
        $served = $this->get("/admin/img/$id")->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertStringContainsString('sandbox', $served->headers->get('Content-Security-Policy'));

        $this->ok('saveWork', $this->filled(['cover' => $id, 'gallery' => [['image' => $id, 'width' => 'Wide']]]));
        $this->ok('publish');

        Storage::disk('public_media')->assertExists("$id.svg");
        $this->assertStringContainsString('sandbox', Storage::disk('public_media')->get('.htaccess'));
        $this->get('/works/full.html')->assertOk()->assertSee("media/$id.svg");
    }

    public function test_an_image_may_be_five_megabytes_and_no_more(): void
    {
        // A real picture, padded to the size wanted.
        $picture = fn (int $bytes) => base64_encode(str_pad(base64_decode(self::PNG), $bytes, "\0"));

        $this->upload('work', 'full.png', 'image/png', $picture(self::FIVE_MB));

        foreach (['work', 'client'] as $kind) {
            $this->refused('/^This image is larger than 5 MB\.$/', 'uploadImage', $kind, 'big.png', 'image/png', $picture(self::FIVE_MB + 1));
        }
    }

    public function test_a_gif_is_still_refused(): void
    {
        $gif = base64_encode(base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));

        $this->refused('/^Images must be JPG, PNG, WebP or SVG\.$/', 'uploadImage', 'work', 'a.gif', 'image/gif', $gif);
        $this->refused('/JPG, PNG, WebP or SVG/', 'uploadImage', 'work', 'a.png', 'image/png', $gif);
    }
}
