<?php

namespace App\Site;

/** Turns published content into the values the Blade pages print. */
class Pages
{
    /** The address used in link previews. */
    private const SITE = 'https://upandabove.id';

    /** A picture or video and, when it has fixed pixels, its size. A video also has its still. */
    public function picture(string $src): ?array
    {
        if ($src === '') {
            return null;
        }
        $still = Video::is($src) ? Video::still($src) : null;
        $shown = $still ?? $src;
        $size = ! str_ends_with(strtolower($shown), '.svg') && is_file(public_path($shown)) ? getimagesize(public_path($shown)) : false;

        return ['src' => $src, 'still' => $still, 'width' => $size ? $size[0] : 0, 'height' => $size ? $size[1] : 0];
    }

    /** A work in the home page and works list grids. */
    public function card(array $work): array
    {
        $scope = [];
        foreach (array_slice($work['scope'], 0, 3) as $i => $name) {
            $scope[] = $i ? Text::lowerFirst(Text::sentence($name)) : Text::sentence($name);
        }

        return [
            'href' => "works/{$work['slug']}.html",
            'title' => Text::plain($work['title']),
            'cover' => $this->picture($work['cover'] ?: ($work['gallery'][0]['image'] ?? '')),
            'desc' => implode(' · ', array_filter([$work['client'], implode(', ', $scope)], fn ($part) => $part !== '')),
        ];
    }

    /** The head of one work's page: title, description and link preview. */
    public function meta(array $work): array
    {
        $title = Text::plain($work['title']);
        $areas = array_map(fn ($name) => Text::lowerFirst(Text::sentence($name)), $work['scope']);
        $description = $title
            .($areas ? ': '.Text::andList($areas) : '')
            .($work['client'] !== '' ? " for {$work['client']}" : '')
            .', by Up+Above.';
        $preview = $work['cover'] !== '' ? $work['cover'] : 'assets/figma/banner.webp';

        return [
            'title' => "$title — Up+Above",
            'description' => $description,
            'ogTitle' => "$title — Up+Above",
            'ogDescription' => $work['info'] !== '' ? $work['info'] : $description,
            // A link preview needs a picture: for a video, its still.
            'ogImage' => self::SITE.'/'.(Video::is($preview) ? Video::still($preview) : $preview),
        ];
    }

    /** The pictures of a work's page; without a gallery, the cover alone. */
    public function gallery(array $work): array
    {
        return $work['gallery'] ?: ($work['cover'] !== '' ? [['image' => $work['cover'], 'width' => 'Wide']] : []);
    }
}
