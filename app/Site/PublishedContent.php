<?php

namespace App\Site;

use App\Models\Publish;
use Illuminate\Support\Facades\Cache;

/**
 * What the public website shows: the content saved with the latest publish. Drafts and unpublished
 * edits are never in it. Cached until the next publish.
 */
class PublishedContent
{
    private const KEY = 'site.content';

    /** @return array{works: list<array>, clients: list<array>} */
    public function current(): array
    {
        $content = Cache::get(self::KEY);
        if ($content === null) {
            // add, not put: a visitor must never overwrite what a publish has just stored.
            Cache::add(self::KEY, $content = $this->latest());
        }

        return $content;
    }

    /** Called after a publish: stores the new content and returns it. */
    public function refresh(): array
    {
        Cache::forever(self::KEY, $content = $this->latest());

        return $content;
    }

    public function forget(): void
    {
        Cache::forget(self::KEY);
    }

    private function latest(): array
    {
        return Publish::whereNotNull('snapshot')->orderByDesc('time')->orderByDesc('id')->first()?->snapshot
            ?? ['works' => [], 'clients' => []];
    }
}
