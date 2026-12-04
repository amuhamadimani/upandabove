<?php

namespace App\Services;

use App\Models\GalleryImage;
use App\Models\ScopeItem;
use App\Models\Work;
use Normalizer;

class WorkService
{
    private const MAX_GALLERY = 10;

    private const MAX_LINK = 300;

    private const MAX_LABEL = 40;

    private const LABELS = [
        'title' => 'Title', 'slug' => 'Web address', 'client' => 'Client', 'year' => 'Year', 'info' => 'About the work',
        'scope' => 'Scope', 'result' => 'Result', 'link_url' => 'Website link', 'link_label' => 'Button text', 'cover' => 'Cover', 'status' => 'Visibility', 'featured' => 'Home page',
    ];

    public function __construct(private ChangeLog $log, private Ordering $ordering, private MediaService $media) {}

    /** Creates a work (no id) or saves an existing one. Returns its id. */
    public function save(array $input, string $me): string
    {
        $title = Cms::clean($input['title'] ?? '');
        $isNew = Cms::clean($input['id'] ?? '') === '';
        $work = $isNew ? new Work : Work::with('scopes', 'gallery')->find($input['id']);
        if (! $work) {
            throw new CmsException('This work no longer exists. It may have been deleted.');
        }
        $id = $isNew ? Cms::nextId(Work::pluck('id'), 'W', 3) : $work->id;

        $gallery = array_values(array_filter($input['gallery'] ?? [], fn ($g) => Cms::clean($g['image'] ?? '') !== ''));
        if (count($gallery) > self::MAX_GALLERY) {
            throw new CmsException('A work holds '.self::MAX_GALLERY.' gallery images at most.');
        }
        $cover = Cms::clean($input['cover'] ?? '');
        $pictures = array_values(array_filter([$cover, ...array_map(fn ($g) => Cms::clean($g['image']), $gallery)]));
        foreach ($pictures as $picture) {
            if (! Cms::isImage($picture)) {
                throw new CmsException('One of the images is not recognised. Upload it again.');
            }
        }
        $this->media->requireStored($pictures);

        $link = $this->link(Cms::clean($input['link_url'] ?? ''));
        $label = Cms::clean($input['link_label'] ?? '');
        if (mb_strlen($label) > self::MAX_LABEL) {
            throw new CmsException('The button text is longer than '.self::MAX_LABEL.' characters.');
        }

        $known = ScopeItem::pluck('id')->flip();
        $scope = array_values(array_unique(array_filter($input['scope'] ?? [], fn ($s) => is_string($s) && isset($known[$s]))));
        $client = Cms::clean($input['client'] ?? '');
        $info = Cms::clean($input['info'] ?? '');
        $this->requireFilled([
            'Title' => $title, 'Cover' => $cover, 'About the work' => $info, 'Scope' => $scope, 'Client' => $client, 'Gallery' => $gallery,
        ]);

        $before = $isNew ? [] : $this->shape($work);

        $work->fill([
            'id' => $id,
            'title' => $title,
            'slug' => $this->uniqueSlug(Cms::clean($input['slug'] ?? '') ?: $title, $id),
            'client' => $client,
            'year' => Cms::clean($input['year'] ?? ''),
            'info' => $info,
            'result' => Cms::clean($input['result'] ?? ''),
            'link_url' => $link,
            'link_label' => $label,
            'cover' => $cover,
            'status' => ($input['status'] ?? '') === 'Draft' ? 'Draft' : 'Visible',
            'featured' => ! empty($input['featured']),
            'sort' => $isNew ? (int) Work::max('sort') + 1 : $work->sort,
            'updated_by' => $me,
        ]);
        $work->updated_at = now();
        $work->save();
        $work->scopes()->detach();
        foreach ($scope as $i => $scopeId) {
            $work->scopes()->attach($scopeId, ['sort' => $i + 1]);
        }
        $this->saveGallery($id, $gallery);

        if ($isNew) {
            $this->log->record($me, 'Works', $id, Cms::plain($title), 'Created', 'New work');
        } elseif ($changed = $this->changed($before, $this->shape($work->load('scopes', 'gallery')))) {
            $this->log->record($me, 'Works', $id, Cms::plain($title), 'Edited', implode(', ', $changed).' changed');
        }

        return $id;
    }

    public function delete(string $id, string $me): void
    {
        $work = Work::find($id);
        if (! $work) {
            throw new CmsException('This work no longer exists.');
        }
        $work->delete(); // its gallery and scope rows go with it
        $this->ordering->renumber(Work::class);
        $this->log->record($me, 'Works', $id, Cms::plain($work->title), 'Deleted', 'Work and its gallery removed');
    }

    public function move(string $id, string $direction, string $me): void
    {
        $work = $this->ordering->move(Work::class, $id, $direction);
        $this->log->record($me, 'Works', 'order:works', 'Works order', 'Edited', Cms::plain($work->title).' moved '.($direction === 'up' ? 'up' : 'down'));
    }

    /**
     * Year, result and the website link may stay empty; these may not, draft or not.
     *
     * @param  array<string, string|array>  $fields  by the names the screen shows, in its order
     */
    private function requireFilled(array $fields): void
    {
        $missing = array_keys(array_filter($fields, fn ($value) => $value === '' || $value === []));
        if ($missing) {
            throw new CmsException('Fill in the required fields: '.implode(', ', $missing).'.');
        }
    }

    /** An empty text, or a full http(s) address: "example.com" is written out as "https://example.com". */
    private function link(string $link): string
    {
        if ($link === '') {
            return '';
        }
        if (! str_contains($link, '://')) {
            $link = "https://$link";
        }
        $parts = parse_url($link) ?: [];
        $web = in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && str_contains($parts['host'] ?? '', '.')
            && strlen($link) <= self::MAX_LINK
            && preg_match('/[\s"<>\\\\\x00-\x1f]/', $link) === 0;
        if (! $web) {
            throw new CmsException('The website link isn\'t a web address. Use one like https://example.com.');
        }

        return $link;
    }

    private function saveGallery(string $workId, array $gallery): void
    {
        $own = GalleryImage::where('work_id', $workId)->pluck('id')->flip()->all();
        $ids = GalleryImage::pluck('id')->all(); // before removing, so a new picture never takes an old one's id
        GalleryImage::where('work_id', $workId)->delete();
        foreach ($gallery as $i => $picture) {
            $id = $picture['id'] ?? null;
            if (is_string($id) && isset($own[$id])) {
                unset($own[$id]); // each old id is used once
            } else {
                $id = $ids[] = Cms::nextId($ids, 'G', 3);
            }
            GalleryImage::create([
                'id' => $id, 'work_id' => $workId, 'image' => Cms::clean($picture['image']),
                'width' => ($picture['width'] ?? '') === 'Wide' ? 'Wide' : 'Narrow', 'sort' => $i + 1,
            ]);
        }
    }

    /** A work as one flat list of texts, to compare before and after a save. */
    private function shape(Work $work): array
    {
        $out = [];
        foreach (array_keys(self::LABELS) as $field) {
            $out[$field] = $field === 'scope' ? $work->scopes->pluck('id')->implode(',') : (string) $work->$field;
        }
        $out['gallery'] = $work->gallery->map(fn ($g) => "$g->image:$g->width")->implode('|');

        return $out;
    }

    /** @return list<string> the names of what differs */
    private function changed(array $before, array $after): array
    {
        $names = [];
        foreach (self::LABELS + ['gallery' => 'Gallery'] as $field => $label) {
            if ($before[$field] !== $after[$field]) {
                $names[] = $label;
            }
        }

        return $names;
    }

    public static function slugify(string $text): string
    {
        $text = mb_strtolower(Cms::plain($text));
        $text = preg_replace('/[\x{0300}-\x{036f}]/u', '', Normalizer::normalize($text, Normalizer::FORM_KD) ?: $text);
        $text = preg_replace('/[^a-z0-9]+/', '-', str_replace('+', ' plus ', $text));

        return trim(substr(trim($text, '-'), 0, 200), '-') ?: 'work';
    }

    private function uniqueSlug(string $text, string $id): string
    {
        $base = self::slugify($text);
        $taken = Work::where('id', '!=', $id)->pluck('slug')->flip();
        $slug = $base;
        for ($n = 2; isset($taken[$slug]); $n++) {
            $slug = "$base-$n";
        }

        return $slug;
    }
}
