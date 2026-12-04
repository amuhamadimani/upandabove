<?php

namespace App\Site;

/** A video is kept as {name}.mp4 with one frame beside it, {name}.webp, shown before it plays. */
class Video
{
    public static function is(string $path): bool
    {
        return str_ends_with($path, '.mp4');
    }

    public static function still(string $path): string
    {
        return substr($path, 0, -4).'.webp';
    }
}
