<?php

namespace App\Services;

use App\Models\Change;
use App\Models\Client;
use App\Models\GalleryImage;
use App\Models\Media;
use App\Models\Publish;
use App\Models\ScopeItem;
use App\Models\Work;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Everything the screens need in one answer, in the shape the old CMS gave it. */
class CmsData
{
    public function get(string $me): array
    {
        $publishes = Publish::query()->orderByDesc('time')->orderByDesc('id')
            ->get(['id', 'time', 'by', 'summary', 'result', 'commit'])->map(fn (Publish $p) => [
                'id' => $p->id, 'time' => $this->time($p->time), 'by' => $p->by, 'summary' => (string) $p->summary,
                'result' => $p->result, 'commit' => $p->commit,
            ]);
        $last = $publishes->firstWhere('result', 'Live');

        return [
            'me' => $me,
            'works' => Work::with('scopes')->orderBy('sort')->orderBy('id')->get()->map(fn (Work $w) => [
                'id' => $w->id, 'title' => $w->title, 'slug' => $w->slug, 'client' => $w->client, 'year' => $this->year($w->year),
                'info' => (string) $w->info, 'scope' => $w->scopes->pluck('id')->implode(','), 'result' => (string) $w->result,
                'link_url' => $w->link_url, 'link_label' => $w->link_label,
                'cover' => $w->cover, 'status' => $w->status, 'featured' => $w->featured, 'order' => $w->sort,
                'updated_at' => $this->time($w->updated_at), 'updated_by' => $w->updated_by,
            ])->all(),
            'gallery' => GalleryImage::query()->orderBy('sort')->orderBy('id')->get()->map(fn (GalleryImage $g) => [
                'id' => $g->id, 'work_id' => $g->work_id, 'image' => $g->image, 'width' => $g->width, 'order' => $g->sort,
            ])->all(),
            'scope' => ScopeItem::query()->orderBy('sort')->orderBy('id')->get()->map(fn (ScopeItem $s) => [
                'id' => $s->id, 'name' => $s->name, 'order' => $s->sort, 'status' => $s->status,
            ])->all(),
            'clients' => Client::query()->orderBy('sort')->orderBy('id')->get()->map(fn (Client $c) => [
                'id' => $c->id, 'name' => $c->name, 'logo' => $c->logo, 'order' => $c->sort,
                'updated_at' => $this->time($c->updated_at), 'updated_by' => $c->updated_by,
            ])->all(),
            // Which uploads are videos, with what the screens say about each.
            'videos' => (object) Media::where('mime', 'like', 'video/%')->get()
                ->mapWithKeys(fn (Media $m) => [$m->id => ['seconds' => $m->duration, 'bytes' => $m->bytes]])->all(),
            'changes' => $this->changes(Change::query()->limit(30)),
            'publishes' => $publishes->take(20)->values()->all(),
            'lastPublish' => $last,
            'pending' => $this->pending(),
            'siteBase' => '/',
            'publishConnected' => true,
            'canSignOut' => true,
        ];
    }

    /**
     * One line per thing that changed since the last publish. Something created and deleted again in
     * between never reached the website, so it isn't waiting to go out.
     */
    public function pending(): array
    {
        $since = Publish::where('result', 'Live')->max('time');
        $recent = $this->changes(Change::query()->when($since, fn ($query) => $query->where('time', '>', $since)));

        return Collection::make($recent) // newest first
            ->groupBy(fn (array $c) => "{$c['area']}|".($c['item_id'] ?: $c['item']))
            ->values()
            ->map(function (Collection $group) {
                [$newest, $oldest] = [$group->first(), $group->last()];

                return [
                    'area' => $newest['area'], 'item_id' => $newest['item_id'], 'item' => $newest['item'],
                    'first' => $oldest['action'],
                    'action' => $newest['action'] === 'Deleted' ? 'Deleted' : ($oldest['action'] === 'Created' ? 'Created' : 'Edited'),
                    'detail' => $group->pluck('detail')->filter()->unique()->take(3)->implode('; '),
                    'by' => $newest['by'], 'time' => $newest['time'],
                ];
            })
            ->reject(fn (array $p) => $p['first'] === 'Created' && $p['action'] === 'Deleted')
            ->map(fn (array $p) => collect($p)->except('first')->all())
            ->values()->all();
    }

    private function changes($query): array
    {
        return $query->orderByDesc('time')->orderByDesc('id')->get()->map(fn (Change $c) => [
            'time' => $this->time($c->time), 'by' => $c->by, 'area' => $c->area, 'item' => $c->item,
            'action' => $c->action, 'detail' => (string) $c->detail, 'item_id' => $c->item_id,
        ])->all();
    }

    /** The same text the old CMS wrote: 2026-11-28T09:30:00.000Z */
    private function time(?Carbon $time): string
    {
        return $time ? $time->copy()->utc()->format('Y-m-d\TH:i:s.v\Z') : '';
    }

    private function year(string $year): int|string
    {
        return preg_match('/^[1-9]\d{0,8}$/', $year) ? (int) $year : $year;
    }
}
