<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Media;
use App\Models\Publish;
use App\Models\Work;
use App\Site\PublishedContent;
use App\Site\Video;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Publishing saves the website's content as one row in `publishes`; the website shows the newest
 * one. Uploads it uses are copied to public/media first, and removed once nothing shows them.
 */
class PublishService
{
    /** An uploaded SVG could carry a script; this keeps it inert when opened directly (Apache). */
    private const ACCESS_RULES = <<<'APACHE'
        <IfModule mod_headers.c>
            Header always set X-Content-Type-Options "nosniff"
            <FilesMatch "\.svg$">
                Header always set Content-Security-Policy "default-src 'none'; style-src 'unsafe-inline'; sandbox"
            </FilesMatch>
        </IfModule>

        APACHE;

    public function __construct(private CmsData $data, private MediaService $media, private PublishedContent $published) {}

    /** Runs inside the write lock's transaction. */
    public function publish(string $me): void
    {
        $waiting = $this->data->pending();
        if (! $waiting) {
            throw new CmsException('Nothing is waiting to publish.');
        }
        $content = $this->siteContent();
        $previous = Publish::whereNotNull('snapshot')->orderByDesc('time')->orderByDesc('id')->first()?->snapshot;
        $summary = implode('; ', array_map(fn ($p) => (Cms::plain($p['item']) ?: $p['area']).' '.strtolower($p['action']), $waiting));

        Publish::create([
            'id' => Cms::nextId(Publish::pluck('id'), 'P', 3),
            'time' => now(),
            'by' => $me,
            'summary' => mb_substr($summary, 0, 300),
            'result' => 'Live',
            'commit' => $this->sorted($content) === $this->sorted($previous) ? 'no change' : 'live',
            'snapshot' => $content,
        ]);
    }

    /** Runs once the publish is saved: show it, then tidy up. Tidying never fails a good publish. */
    public function afterPublish(): void
    {
        $content = $this->published->refresh();
        try {
            $this->removeUnshown($content);
            $this->media->sweepAbandoned();
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The same shape as the old content/site.json. Only visible works go out. A picture the website
     * already has keeps its path; an upload becomes media/{id}.{ext} and is made public.
     */
    private function siteContent(): array
    {
        $works = Work::with('scopes', 'gallery')->where('status', 'Visible')->orderBy('sort')->orderBy('id')->get()
            ->map(fn (Work $w) => [
                'title' => Cms::clean($w->title),
                'slug' => $w->slug,
                'client' => Cms::clean($w->client),
                'year' => Cms::clean($w->year),
                'info' => Cms::clean($w->info),
                'scope' => $w->scopes->pluck('name')->all(),
                'result' => Cms::clean($w->result),
                'cover' => $this->path($w->cover),
                'featured' => $w->featured,
                'gallery' => $w->gallery->where('image', '!=', '')->values()
                    ->map(fn ($g) => ['image' => $this->path($g->image), 'width' => $g->width])->all(),
                // Only works that have one carry it, so publishing the others reads as before.
                ...($w->link_url === '' ? [] : ['link' => ['url' => $w->link_url, 'label' => $w->link_label ?: 'Visit website']]),
            ])->all();
        $clients = Client::where('logo', '!=', '')->orderBy('sort')->orderBy('id')->get()
            ->map(fn (Client $c) => ['name' => $c->name, 'logo' => $this->path($c->logo)])->all();

        return compact('works', 'clients');
    }

    private function path(string $image): string
    {
        if (! Cms::isUpload($image)) {
            return $image;
        }
        $media = Media::find($image);
        if (! $media || ! $this->media->isStored($media)) {
            throw new CmsException('An image is missing from storage. Upload it again.');
        }
        Storage::disk('public_media')->put('.htaccess', self::ACCESS_RULES);
        $this->media->makePublic($media);

        return 'media/'.$this->media->fileName($media);
    }

    private function removeUnshown(array $content): void
    {
        $shown = [];
        array_walk_recursive($content, function ($value) use (&$shown) {
            if (is_string($value) && str_starts_with($value, 'media/')) {
                $shown[basename($value)] = true;
                if (Video::is($value)) {
                    $shown[basename(Video::still($value))] = true;
                }
            }
        });
        $disk = Storage::disk('public_media');
        foreach ($disk->files() as $file) {
            if (preg_match('/^[a-f0-9]{16}\.\w+$/', $file) && ! isset($shown[$file])) {
                $disk->delete($file);
            }
        }
    }

    /** The content with keys in one order, so two copies of the same content compare equal. */
    private function sorted(?array $content): array
    {
        $content ??= [];
        if (! array_is_list($content)) {
            ksort($content);
        }

        return array_map(fn ($value) => is_array($value) ? $this->sorted($value) : $value, $content);
    }
}
