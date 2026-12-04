<?php

namespace App\Services;

use App\Models\Client;
use App\Models\GalleryImage;
use App\Models\Media;
use App\Models\Work;
use App\Site\Video;
use finfo;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Uploaded pictures and videos. They are kept in storage/app/media as {id}.{ext}: photos as WebP no
 * wider than the website can use, SVGs as they are, videos as a compressed MP4 with a still
 * beside it. The type comes from the file's content, never from its name or from what the browser
 * says it is.
 */
class MediaService
{
    public const TYPES = [
        'work' => ['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml'],
        'client' => ['image/svg+xml', 'image/png', 'image/webp'],
    ];

    private const MAX_WIDTH = ['work' => 2400, 'client' => 1200];

    private const QUALITY = 82;

    private const MAX_BYTES = 5 * 1024 * 1024;

    private const MAX_PIXELS = 40_000_000; // what fits in the server's memory while resizing

    private const ABANDONED_AFTER_HOURS = 24;

    public function __construct(private VideoCompressor $videos) {}

    /**
     * A video from the CMS screens, compressed before it is kept. The original isn't stored.
     *
     * @return array{id: string, name: string, seconds: float, bytes: int}
     */
    public function uploadVideo(string $path, string $fileName): array
    {
        File::ensureDirectoryExists($folder = storage_path('app/compressing/'.bin2hex(random_bytes(8))));
        try {
            $made = $this->videos->compress($path, $folder);
            $id = bin2hex(random_bytes(8));
            $disk = Storage::disk('media');
            $disk->put("$id.mp4", File::get($made['video']));
            $disk->put("$id.webp", File::get($made['still']));
            $media = Media::create([
                'id' => $id, 'kind' => 'work', 'mime' => 'video/mp4', 'original_name' => $this->safeName($fileName),
                'bytes' => $disk->size("$id.mp4"), 'width' => $made['width'], 'height' => $made['height'],
                'duration' => round($made['seconds'], 2), 'path' => "media/$id.mp4",
            ]);

            return ['id' => $id, 'name' => $media->original_name, 'seconds' => $media->duration, 'bytes' => $media->bytes];
        } finally {
            File::deleteDirectory($folder);
        }
    }

    /**
     * An upload from the CMS screens. Nothing is logged here: the change counts once the work or
     * logo using the picture is saved.
     *
     * @return array{id: string, name: string}
     */
    public function upload(string $kind, string $fileName, string $mimeType, string $base64): array
    {
        if (! isset(self::TYPES[$kind])) {
            throw new CmsException('Unknown upload.');
        }
        if (! in_array($mimeType, self::TYPES[$kind], true)) {
            throw new CmsException($this->wrongType($kind));
        }
        // Checked before decoding too, so a huge text is never unpacked.
        $tooLarge = new CmsException('This image is larger than 5 MB.');
        if (strlen($base64) > intdiv(self::MAX_BYTES + 2, 3) * 4) {
            throw $tooLarge;
        }
        $bytes = base64_decode($base64, true);
        if ($bytes === false) {
            throw new CmsException('This file couldn\'t be read. Try uploading it again.');
        }
        if ($bytes === '') {
            throw new CmsException('This file is empty.');
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw $tooLarge;
        }
        $name = $this->safeName($fileName);

        return ['id' => $this->store($bytes, $kind, $name)->id, 'name' => $name];
    }

    private function safeName(string $fileName): string
    {
        return mb_substr(preg_replace('/[^A-Za-z0-9_.\- ]+/', '_', Cms::clean($fileName)) ?: 'upload', 0, 255);
    }

    /** An upload that isn't stored any more can't be used: say so now, not when publishing. */
    public function requireStored(array $images): void
    {
        foreach (array_filter($images, Cms::isUpload(...)) as $id) {
            $media = Media::find($id);
            if (! $media || ! $this->isStored($media)) {
                throw new CmsException('One of the images is no longer stored. Upload it again.');
            }
        }
    }

    /** @return list<string> every upload a work or a client logo uses right now */
    public function used(): array
    {
        return Work::pluck('cover')->concat(GalleryImage::pluck('image'))->concat(Client::pluck('logo'))
            ->filter(fn ($value) => Cms::isUpload($value))->unique()->values()->all();
    }

    /** Deletes the pictures that were used before a change and are used by nothing now. */
    public function dropUnused(array $before): void
    {
        Media::whereIn('id', array_diff($before, $this->used()))->get()->each($this->delete(...));
    }

    /** Uploads never saved into anything (a form closed halfway) are removed a day later. */
    public function sweepAbandoned(): int
    {
        $old = Media::whereNotIn('id', $this->used())->where('created_at', '<', now()->subHours(self::ABANDONED_AFTER_HOURS))->get();
        $old->each($this->delete(...));

        return $old->count();
    }

    public function isStored(Media $media): bool
    {
        return collect($this->fileNames($media))->every(fn ($name) => Storage::disk('media')->exists($name));
    }

    private function delete(Media $media): void
    {
        Storage::disk('media')->delete($this->fileNames($media));
        $media->delete();
    }

    private function wrongType(string $kind): string
    {
        return $kind === 'client' ? 'Logos must be SVG, PNG or WebP.' : 'Images must be JPG, PNG, WebP or SVG.';
    }

    public function store(string $bytes, string $kind, string $name, ?string $id = null): Media
    {
        $mime = $this->typeOf($bytes);
        if (! in_array($mime, self::TYPES[$kind], true)) {
            throw new CmsException($this->wrongType($kind));
        }
        $width = $height = null;
        $extension = 'svg';
        if ($mime !== 'image/svg+xml') {
            [$bytes, $width, $height] = $this->toWebp($bytes, $mime, self::MAX_WIDTH[$kind]);
            $mime = 'image/webp';
            $extension = 'webp';
        }
        $id ??= bin2hex(random_bytes(8));
        Storage::disk('media')->put("$id.$extension", $bytes);

        return Media::updateOrCreate(['id' => $id], [
            'kind' => $kind, 'mime' => $mime, 'original_name' => $name, 'bytes' => strlen($bytes),
            'width' => $width, 'height' => $height, 'path' => "media/$id.$extension",
        ]);
    }

    /** The file's name inside both the private and the public picture folder. */
    public function fileName(Media $media): string
    {
        return basename($media->path);
    }

    /** @return list<string> everything kept for an upload: its file and, for a video, the still */
    private function fileNames(Media $media): array
    {
        $name = $this->fileName($media);

        return Video::is($name) ? [$name, Video::still($name)] : [$name];
    }

    /** Puts a copy where the public website can load it. */
    public function makePublic(Media $media): void
    {
        foreach ($this->fileNames($media) as $name) {
            Storage::disk('public_media')->put($name, Storage::disk('media')->get($name));
        }
    }

    private function typeOf(string $bytes): string
    {
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $textual = in_array($mime, ['image/svg+xml', 'image/svg', 'text/xml', 'application/xml', 'text/plain', 'text/html'], true);
        // An SVG is a text file whose first element is <svg>.
        $isSvg = $textual && preg_match('/\A(?:\xEF\xBB\xBF)?\s*(?:(?:<\?xml[^>]*\?>|<!--.*?-->|<!DOCTYPE[^>\[]*>)\s*)*<svg[\s>\/]/is', $bytes) === 1;

        return $isSvg ? 'image/svg+xml' : $mime;
    }

    /** @return array{0: string, 1: int, 2: int} the picture as WebP, its width and height */
    private function toWebp(string $bytes, string $mime, int $maxWidth): array
    {
        $size = @getimagesizefromstring($bytes);
        if (! $size || ! $size[0] || ! $size[1]) {
            throw new CmsException('This image can\'t be read. Try saving it again.');
        }
        [$width, $height] = $size;
        if ($width * $height > self::MAX_PIXELS) {
            throw new CmsException('This image has too many pixels. Make it smaller and upload it again.');
        }
        // The CMS screens already send small WebP files: those are kept exactly as they came.
        if ($mime === 'image/webp' && $width <= $maxWidth) {
            return [$bytes, $width, $height];
        }
        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            throw new CmsException('This image can\'t be read. Try saving it again.');
        }
        if ($mime === 'image/jpeg') {
            $image = $this->upright($image, $bytes);
        }
        imagepalettetotruecolor($image);
        if (imagesx($image) > $maxWidth) {
            $image = $this->narrowed($image, $maxWidth);
        }
        imagesavealpha($image, true);
        ob_start();
        imagewebp($image, null, self::QUALITY);

        return [(string) ob_get_clean(), imagesx($image), imagesy($image)];
    }

    private function narrowed(\GdImage $image, int $width): \GdImage
    {
        $height = max(1, (int) round(imagesy($image) * $width / imagesx($image)));
        $smaller = imagecreatetruecolor($width, $height);
        imagealphablending($smaller, false); // keep see-through parts see-through
        imagecopyresampled($smaller, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        return $smaller;
    }

    /** Phone photos say in their EXIF data which way up they are. */
    private function upright(\GdImage $image, string $bytes): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $degrees = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;

        return $degrees ? imagerotate($image, $degrees, 0) : $image;
    }
}
