<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;

class UploadSecurityTest extends CmsTestCase
{
    public function test_a_php_file_renamed_png_is_refused(): void
    {
        $php = base64_encode("<?php system(\$_GET['c']);");

        $this->refused('/JPG, PNG, WebP or SVG/', 'uploadImage', 'work', 'shell.png', 'image/png', $php);
        $this->refused('/SVG, PNG or WebP/', 'uploadImage', 'client', 'shell.svg', 'image/svg+xml', $php);
        $this->refused('/SVG, PNG or WebP/', 'uploadImage', 'client', 'shell.svg', 'image/svg+xml', base64_encode('<html><script>alert(1)</script></html>'));

        $this->assertSame([], Storage::disk('media')->allFiles());
    }

    public function test_text_that_is_not_base64_is_refused(): void
    {
        $this->refused('/./', 'uploadImage', 'work', 'a.png', 'image/png', '!!! not base64 !!!');
    }

    public function test_an_svg_with_a_script_can_only_run_sandboxed(): void
    {
        $svg = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(2)</script></svg>';
        $id = $this->upload('client', 'x.svg', 'image/svg+xml', base64_encode($svg));

        $response = $this->get("/admin/img/$id")->assertOk()->assertHeader('Content-Type', 'image/svg+xml');

        $this->assertSame("default-src 'none'; style-src 'unsafe-inline'; sandbox", $response->headers->get('Content-Security-Policy'));
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_the_stored_name_never_comes_from_the_upload(): void
    {
        $id = $this->upload('work', '../../public/index.php');

        $this->assertSame(["$id.webp"], Storage::disk('media')->allFiles());
    }

    public function test_a_picture_with_far_too_many_pixels_is_refused(): void
    {
        // A tiny PNG whose header claims 20000 x 20000 pixels.
        $bytes = base64_decode(self::PNG);
        $header = 'IHDR'.pack('NN', 20000, 20000).substr($bytes, 24, 5);
        $bomb = substr($bytes, 0, 12).$header.pack('N', crc32($header)).substr($bytes, 33);

        $this->refused('/too many pixels/', 'uploadImage', 'work', 'bomb.png', 'image/png', base64_encode($bomb));
    }

    public function test_a_body_larger_than_the_server_takes_gets_a_plain_answer(): void
    {
        $this->call('POST', '/admin/api/uploadImage', server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'CONTENT_LENGTH' => 999_999_999,
        ], content: '{}')->assertStatus(413)->assertExactJson(['error' => 'This is too large to send.']);
    }

    public function test_the_server_settings_allow_a_fifty_megabyte_video(): void
    {
        $ini = parse_ini_file(public_path('.user.ini'));

        $this->assertSame(['52M', '55M', '256M'], [$ini['upload_max_filesize'], $ini['post_max_size'], $ini['memory_limit']]);
        $this->assertStringContainsString('upload_max_filesize=52M -d post_max_size=55M', file_get_contents(base_path('scripts/serve.sh')));
    }

    public function test_only_sixteen_hex_characters_name_a_picture(): void
    {
        foreach (['abc', '0123456789ABCDEF', '0123456789abcdef.php', str_repeat('a', 17)] as $id) {
            $this->get("/admin/img/$id")->assertNotFound();
        }
    }
}
