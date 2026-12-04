<?php

namespace App\Site;

/** How the website writes titles, lists and sentences (ported from the old build script). */
class Text
{
    /** A title without its highlight stars. */
    public static function plain(string $title): string
    {
        return trim(str_replace('*', '', $title));
    }

    /** Safe HTML for a title: words between *stars* are highlighted. */
    public static function marked(string $title): string
    {
        return preg_replace('/\*([^*]+)\*/', '<span class="hl">$1</span>', e($title));
    }

    /** Safe HTML for typed text, keeping its line breaks. */
    public static function lines(string $text): string
    {
        return preg_replace('/\r?\n/', '<br>', e($text));
    }

    /** "Brand Strategy & Positioning" reads as "Brand strategy & positioning"; words in capitals stay. */
    public static function sentence(string $name): string
    {
        $parts = preg_split('/(\s+|-)/u', $name, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => $part) {
            if ($i > 0 && preg_match('/^[A-Z][a-z]+$/', $part)) {
                $parts[$i] = strtolower($part);
            }
        }

        return implode('', $parts);
    }

    public static function lowerFirst(string $text): string
    {
        return preg_match('/^[A-Z][a-z]/', $text) ? lcfirst($text) : $text;
    }

    /** "a, b and c" */
    public static function andList(array $items): string
    {
        if (count($items) < 2) {
            return implode('', $items);
        }
        $last = array_pop($items);

        return implode(', ', $items)." and $last";
    }
}
