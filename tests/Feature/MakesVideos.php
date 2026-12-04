<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\TestResponse;

/** Small real videos, drawn by ffmpeg, and the upload the screens send. */
trait MakesVideos
{
    /** @var array<string, string> made once per test run */
    private static array $videos = [];

    protected function video(string $size = '320x240', float $seconds = 1, string $ext = 'mp4'): UploadedFile
    {
        $key = "$size-$seconds.$ext";
        if (! isset(self::$videos[$key])) {
            $path = sys_get_temp_dir().'/cms-test-'.getmypid()."-$key";
            // A moving picture with a tone, so there is sound to take away.
            $codecs = $ext === 'webm' ? ['-c:v', 'libvpx', '-c:a', 'libvorbis'] : ['-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac'];
            if ($ext === 'webm') {
                $codecs = ['-c:v', 'libvpx', '-c:a', 'libopus'];
            }
            Process::timeout(60)->run([
                config('cms.ffmpeg'), '-nostdin', '-v', 'error', '-y',
                '-f', 'lavfi', '-i', "testsrc=size=$size:rate=".($seconds > 5 ? 2 : 25),
                '-f', 'lavfi', '-i', 'sine=frequency=440',
                '-t', (string) $seconds, '-strict', '-2', ...$codecs, $path,
            ])->throw();
            self::$videos[$key] = $path;
        }

        return $this->file(self::$videos[$key], "clip.$ext");
    }

    /** A copy, because an upload may be moved or deleted. */
    protected function file(string $path, string $name): UploadedFile
    {
        $copy = tempnam(sys_get_temp_dir(), 'cms-upload-');
        copy($path, $copy);

        return new UploadedFile($copy, $name, null, null, true);
    }

    protected function text(string $content, string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'cms-upload-');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    protected function sendVideo(UploadedFile $file): TestResponse
    {
        return $this->post('/admin/api/uploadVideo', ['video' => $file], ['Accept' => 'application/json']);
    }

    /** An upload that must work; returns the new id. */
    protected function uploadedVideo(string $size = '320x240', float $seconds = 1, string $ext = 'mp4'): string
    {
        $response = $this->sendVideo($this->video($size, $seconds, $ext));
        $this->assertSame(200, $response->status(), (string) $response->json('error'));

        return $response->json('value.id');
    }
}
