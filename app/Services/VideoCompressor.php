<?php

namespace App\Services;

use finfo;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Turns an uploaded video into what the website plays: a small MP4 (H.264, no sound) and its first
 * frame as a WebP still. ffmpeg does the work. It is told what kind of file it is reading and may
 * open local files only, so a playlist or another trick file can't make it fetch anything else.
 */
class VideoCompressor
{
    public const MAX_SECONDS = 30;

    private const MAX_SIDE = 1920; // pixels, either way

    private const MAX_SOURCE_PIXELS = 4096 * 4096; // what the server's memory can take

    private const TIME_LIMIT = 300; // seconds of work before giving up

    /** What the file's bytes say it is => the one reader ffmpeg may use for it. */
    private const READERS = [
        'video/mp4' => 'mov', 'video/x-m4v' => 'mov', 'video/quicktime' => 'mov',
        'video/webm' => 'matroska', 'video/x-matroska' => 'matroska',
    ];

    private const UNREADABLE = 'This video can\'t be read. Try exporting it again.';

    /**
     * @param  string  $folder  where the two new files go
     * @return array{video: string, still: string, width: int, height: int, seconds: float}
     */
    public function compress(string $source, string $folder): array
    {
        $reader = self::READERS[(string) (new finfo(FILEINFO_MIME_TYPE))->file($source)]
            ?? throw new CmsException('Videos must be MP4, MOV or WebM.');
        $this->requireTools();
        $input = ['-protocol_whitelist', 'file', '-f', $reader];

        $found = $this->probe($source, $input);
        if ($found['width'] * $found['height'] > self::MAX_SOURCE_PIXELS) {
            throw new CmsException('This video has too many pixels. Export it at 4K or smaller.');
        }
        $this->requireShort($found['seconds']);

        $video = "$folder/video.mp4";
        $side = self::MAX_SIDE;
        $this->ffmpeg([
            ...$input, '-i', $source,
            '-map', '0:v:0', '-an', '-sn', '-dn', '-map_metadata', '-1',
            '-t', (string) (self::MAX_SECONDS + 5), // some files don't say how long they are
            '-vf', "scale=w='min($side,iw)':h='min($side,ih)':force_original_aspect_ratio=decrease:force_divisible_by=2",
            '-fpsmax', '30', '-c:v', 'libx264', '-preset', 'medium', '-crf', '26', '-maxrate', '3M', '-bufsize', '6M',
            '-pix_fmt', 'yuv420p', '-movflags', '+faststart', '-f', 'mp4', $video,
        ]);
        $made = $this->probe($video, ['-f', 'mov']);
        $this->requireShort($made['seconds']);

        $frame = "$folder/still.png";
        $this->ffmpeg(['-f', 'mov', '-i', $video, '-frames:v', '1', $frame]);
        $image = @imagecreatefrompng($frame);
        if (! $image || ! imagewebp($image, $still = "$folder/still.webp", 82)) {
            throw new CmsException(self::UNREADABLE);
        }

        return ['video' => $video, 'still' => $still, 'width' => $made['width'], 'height' => $made['height'], 'seconds' => (float) $made['seconds']];
    }

    private function requireTools(): void
    {
        try {
            $ready = Process::run([config('cms.ffmpeg'), '-version'])->successful()
                && Process::run([config('cms.ffprobe'), '-version'])->successful();
        } catch (Throwable $e) { // the host forbids running programs
            report($e);
            $ready = false;
        }
        if (! $ready) {
            throw new CmsException('This server can\'t compress videos: ffmpeg isn\'t available. Ask whoever looks after the website.');
        }
    }

    /** @return array{width: int, height: int, seconds: ?float} */
    private function probe(string $file, array $input): array
    {
        $run = Process::timeout(60)->run([config('cms.ffprobe'), '-v', 'error', ...$input,
            '-select_streams', 'v:0', '-show_entries', 'stream=width,height:format=duration', '-of', 'json', $file]);
        $found = $run->successful() ? json_decode($run->output(), true) : null;
        $width = (int) ($found['streams'][0]['width'] ?? 0);
        $height = (int) ($found['streams'][0]['height'] ?? 0);
        if (! $width || ! $height) {
            Log::info('Video refused by ffprobe', ['why' => trim($run->errorOutput())]);
            throw new CmsException(self::UNREADABLE);
        }
        $seconds = $found['format']['duration'] ?? null;

        return ['width' => $width, 'height' => $height, 'seconds' => is_numeric($seconds) ? (float) $seconds : null];
    }

    private function requireShort(?float $seconds): void
    {
        // Half a second of grace: "30 second" exports often run a few frames over.
        if ($seconds !== null && $seconds > self::MAX_SECONDS + 0.5) {
            throw new CmsException('Videos can be '.self::MAX_SECONDS.' seconds at most. This one is '.(int) ceil($seconds - 0.5).' seconds.');
        }
    }

    private function ffmpeg(array $arguments): void
    {
        try {
            $run = Process::timeout(self::TIME_LIMIT)->run([config('cms.ffmpeg'), '-nostdin', '-v', 'error', '-y', ...$arguments]);
        } catch (ProcessTimedOutException) {
            throw new CmsException('Compressing took too long. Try a shorter or smaller video.');
        }
        if ($run->failed()) {
            Log::warning('ffmpeg failed', ['why' => trim($run->errorOutput())]);
            throw new CmsException(self::UNREADABLE);
        }
    }
}
