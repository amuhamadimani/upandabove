<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

/** Videos for a cover or the gallery, compressed by ffmpeg. Needs ffmpeg and ffprobe installed. */
class VideoUploadTest extends CmsTestCase
{
    use MakesVideos;

    /** What the stored MP4 holds: its streams and length. */
    private function inside(string $id): array
    {
        $path = Storage::disk('media')->path("$id.mp4");

        return json_decode(Process::run([config('cms.ffprobe'), '-v', 'error', '-show_entries',
            'stream=codec_type,codec_name,width,height,pix_fmt:format=duration', '-of', 'json', $path])->throw()->output(), true);
    }

    public static function formats(): array
    {
        return [['mp4'], ['mov'], ['webm']];
    }

    #[DataProvider('formats')]
    public function test_a_video_becomes_a_web_mp4_without_sound_and_a_still(string $ext): void
    {
        $id = $this->uploadedVideo(ext: $ext);

        $media = Media::findOrFail($id);
        $this->assertSame(['work', 'video/mp4', 320, 240, "media/$id.mp4"], [$media->kind, $media->mime, $media->width, $media->height, $media->path]);
        $this->assertEqualsWithDelta(1.0, (float) $media->duration, 0.15);
        $this->assertSame(Storage::disk('media')->size("$id.mp4"), $media->bytes);
        $streams = $this->inside($id)['streams'];
        $this->assertCount(1, $streams); // the sound is gone
        $this->assertSame(['h264', 'yuv420p'], [$streams[0]['codec_name'], $streams[0]['pix_fmt']]);
        $still = getimagesizefromstring(Storage::disk('media')->get("$id.webp"));
        $this->assertSame([320, 240, 'image/webp'], [$still[0], $still[1], $still['mime']]);
        // The index comes first, so playing starts before the whole file has arrived.
        $bytes = Storage::disk('media')->get("$id.mp4");
        $this->assertLessThan(strpos($bytes, 'mdat'), strpos($bytes, 'moov'));
    }

    public function test_the_answer_says_what_was_made(): void
    {
        $value = $this->sendVideo($this->video())->assertOk()->json('value');

        $this->assertSame(['id', 'name', 'seconds', 'bytes'], array_keys($value));
        $this->assertSame('clip.mp4', $value['name']);
        $this->assertEquals($value['bytes'], $this->ok('getData')['videos'][$value['id']]['bytes']);
        $this->assertEqualsWithDelta(1.0, $this->ok('getData')['videos'][$value['id']]['seconds'], 0.15);
    }

    public static function sizes(): array
    {
        return [
            'wide 1440p' => ['2560x1440', 1920, 1080],
            'tall 4K' => ['2160x3840', 1080, 1920],
            'odd pixels' => ['321x241', 320, 240],
        ];
    }

    #[DataProvider('sizes')]
    public function test_large_videos_are_made_smaller(string $size, int $width, int $height): void
    {
        // yuv420p needs even sides, so an odd source is drawn in a format that allows them.
        $id = $size === '321x241' ? $this->oddVideo($size) : $this->uploadedVideo($size, 0.2);

        $this->assertSame([$width, $height], [$this->inside($id)['streams'][0]['width'], $this->inside($id)['streams'][0]['height']]);
    }

    private function oddVideo(string $size): string
    {
        $path = sys_get_temp_dir().'/cms-test-odd-'.getmypid().'.mp4';
        Process::run([config('cms.ffmpeg'), '-nostdin', '-v', 'error', '-y', '-f', 'lavfi', '-i', "testsrc=size=$size:rate=25",
            '-t', '0.2', '-c:v', 'libx264', '-pix_fmt', 'yuv444p', $path])->throw();

        return $this->sendVideo($this->file($path, 'odd.mp4'))->assertOk()->json('value.id');
    }

    public function test_a_video_longer_than_thirty_seconds_is_refused(): void
    {
        $this->sendVideo($this->video('64x64', 33))->assertStatus(400)->assertJson(['error' => 'Videos can be 30 seconds at most. This one is 33 seconds.']);

        $this->assertSame(0, Media::count());
        $this->assertSame([], Storage::disk('media')->allFiles());
    }

    public static function pretenders(): array
    {
        return [
            'text' => ['just words', 'clip.mp4', 'Videos must be MP4, MOV or WebM.'],
            // A playlist would make ffmpeg fetch other files if it were read as one.
            'playlist' => ["#EXTM3U\n#EXTINF:1,\nfile:///etc/passwd\n", 'clip.mp4', 'Videos must be MP4, MOV or WebM.'],
            'broken' => ["\0\0\0\x18ftypmp42\0\0\0\0mp42isom".str_repeat("\x07", 200), 'clip.mp4', 'This video can\'t be read. Try exporting it again.'],
        ];
    }

    #[DataProvider('pretenders')]
    public function test_other_files_are_refused(string $content, string $name, string $why): void
    {
        $this->sendVideo($this->text($content, $name))->assertStatus(400)->assertJson(['error' => $why]);

        $this->assertSame(0, Media::count());
    }

    public function test_fifty_megabytes_is_the_most(): void
    {
        $this->sendVideo(UploadedFile::fake()->create('big.mp4', 50 * 1024 + 1, 'video/mp4'))
            ->assertStatus(400)->assertJson(['error' => 'This video is larger than 50 MB.']);
        $this->post('/admin/api/uploadVideo', [], ['Accept' => 'application/json'])
            ->assertStatus(400)->assertJson(['error' => 'Choose a video first.']);
    }

    public function test_a_server_without_ffmpeg_says_so(): void
    {
        $file = $this->video();
        config(['cms.ffmpeg' => '/nowhere/ffmpeg']);

        $this->sendVideo($file)->assertStatus(400)->assertJson(['error' => 'This server can\'t compress videos: ffmpeg isn\'t available. Ask whoever looks after the website.']);
    }

    public function test_signing_in_comes_first(): void
    {
        $file = $this->video();
        $this->app['auth']->logout();
        $this->app['auth']->forgetGuards();

        $this->sendVideo($file)->assertStatus(401);
        $this->assertSame(0, Media::count());
    }

    public function test_a_video_cannot_be_a_client_logo(): void
    {
        $id = $this->uploadedVideo();

        $this->refused('/logo has to be a picture/', 'addClient', 'Acme', $id);
        $this->refused('/logo has to be a picture/', 'replaceClientLogo', Client::firstOrFail()->id, $id);
    }

    public function test_the_screens_can_play_it_and_show_its_still(): void
    {
        $id = $this->uploadedVideo();

        $video = $this->get("/admin/img/$id")->assertOk()->assertHeader('Content-Type', 'video/mp4');
        $this->assertStringContainsString('private', $video->headers->get('Cache-Control'));
        // Safari only plays a video it can ask for in parts.
        $this->get("/admin/img/$id", ['Range' => 'bytes=0-9'])->assertStatus(206)->assertHeader('Content-Length', '10');
        $this->get("/admin/img/$id?still=1")->assertOk()->assertHeader('Content-Type', 'image/webp');
    }

    public function test_publishing_shows_it_and_deleting_removes_both_files(): void
    {
        $cover = $this->uploadedVideo();
        $inside = $this->uploadedVideo(ext: 'webm');
        $data = $this->ok('getData');
        $work = $this->work($data, 'W001');
        $this->ok('saveWork', $this->asInput($work, ['cover' => $cover, 'featured' => true, 'gallery' => [['image' => $inside, 'width' => 'Wide']]]));
        $this->travel(1)->seconds();
        $this->ok('publish');

        foreach (["$cover.mp4", "$cover.webp", "$inside.mp4", "$inside.webp"] as $file) {
            Storage::disk('public_media')->assertExists($file);
        }
        $this->get("/works/{$work['slug']}.html")->assertOk()
            ->assertSee("<video src=\"../media/$inside.mp4\" poster=\"../media/$inside.webp\" muted loop playsinline preload=\"none\" data-loop aria-label=", false)
            // A link preview needs a picture, not a video.
            ->assertSee("<meta property=\"og:image\" content=\"https://upandabove.id/media/$cover.webp\">", false);
        foreach (['/', '/work.html'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee("<video src=\"media/$cover.mp4\" poster=\"media/$cover.webp\" muted loop playsinline preload=\"none\" data-loop aria-label=", false)
                ->assertDontSee("<img src=\"media/$cover.mp4\"", false);
        }

        $this->travel(1)->seconds();
        $this->ok('deleteWork', 'W001');
        $this->travel(1)->seconds();
        $this->ok('publish');

        $this->assertSame([], Storage::disk('media')->allFiles());
        $this->assertSame(['.htaccess'], Storage::disk('public_media')->allFiles());
    }
}
