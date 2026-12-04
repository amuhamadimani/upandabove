<?php

namespace App\Services;

/** Small rules every part of the CMS shares (the old CMS's helpers). */
class Cms
{
    public static function clean(mixed $value): string
    {
        return trim((string) ($value ?? ''));
    }

    /** A title without its highlight stars. */
    public static function plain(string $title): string
    {
        return str_replace('*', '', self::clean($title));
    }

    public static function isUpload(string $value): bool
    {
        return preg_match('/^[a-f0-9]{16}$/D', $value) === 1;
    }

    /** An image is a file already on the website ("assets/...") or an upload: 16 hex characters. */
    public static function isImage(string $value): bool
    {
        return self::isUpload($value) || (preg_match('#^assets/[\w\-./]+$#D', $value) === 1 && ! str_contains($value, '..'));
    }

    /** The next id after the highest one in use, such as W005. */
    public static function nextId(iterable $ids, string $prefix, int $width): string
    {
        $highest = 0;
        foreach ($ids as $id) {
            if (str_starts_with($id, $prefix)) {
                $highest = max($highest, (int) substr($id, strlen($prefix)));
            }
        }

        return $prefix.str_pad((string) ($highest + 1), $width, '0', STR_PAD_LEFT);
    }
}
