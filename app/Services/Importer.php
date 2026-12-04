<?php

namespace App\Services;

use App\Models\Change;
use App\Models\Client;
use App\Models\GalleryImage;
use App\Models\Media;
use App\Models\Publish;
use App\Models\ScopeItem;
use App\Models\Work;
use App\Site\PublishedContent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Moves the old data in: everything the CMS holds is replaced, in one transaction, by what the
 * source says. The source is the old CMS's `getData` answer with its uploads, or, without one, the
 * website's content/site.json. Ids and order are kept.
 */
class Importer
{
    /** The scope list the old CMS started with, in its order. */
    private const SCOPES = [
        'Brand Strategy & Positioning', 'Brand Identity', 'Event Concept', 'Marketing Comms Strategy & Planning',
        'Brand Experience', 'Event Production', 'Event Operations', 'Creative Design Solution', 'Out-of-Home',
    ];

    private const TABLES = ['publishes', 'changes', 'gallery_images', 'work_scope', 'works', 'scopes', 'clients', 'media'];

    public function __construct(private MediaService $media, private PublishedContent $published) {}

    /** @return array<string, int> how many rows came in */
    public function run(string $siteFile, ?string $dataFile, ?string $mediaDir, bool $force): array
    {
        $site = $this->json($siteFile);
        $root = dirname($siteFile, 2); // content/site.json names pictures from the repository's folder
        $source = $dataFile ? $this->json($dataFile) : $this->fromSite($site, Carbon::createFromTimestamp(filemtime($siteFile), 'UTC')->toIso8601ZuluString('millisecond'));
        $source = $source['value'] ?? $source;
        foreach (['works', 'gallery', 'scope', 'clients', 'changes', 'publishes'] as $part) {
            if (! is_array($source[$part] ?? null)) {
                throw new CmsException("The data file has no \"$part\" list.");
            }
        }
        if (! $force && $this->hasNewerEdits($source)) {
            throw new CmsException('This CMS has changes the file doesn\'t know about. Importing would lose them; use --force only if that is what you want.');
        }
        $uploads = $this->uploads($source, $mediaDir, $root);

        DB::transaction(function () use ($source, $site, $root, $siteFile, $uploads) {
            foreach (self::TABLES as $table) {
                DB::table($table)->delete();
            }
            foreach ($uploads as $id => [$file, $kind]) {
                $this->media->store(File::get($file), $kind, basename($file), $id);
            }
            $this->rows($source);
            $this->snapshot($source, $site, $root, $siteFile);
        });
        $this->published->forget();

        return [
            'works' => Work::count(), 'scope items' => ScopeItem::count(), 'gallery images' => GalleryImage::count(),
            'logos' => Client::count(), 'uploads' => Media::count(), 'changes' => Change::count(), 'publishes' => Publish::count(),
        ];
    }

    private function json(string $file): array
    {
        if (! is_file($file)) {
            throw new CmsException("File not found: $file");
        }
        $value = json_decode(File::get($file), true);
        if (! is_array($value)) {
            throw new CmsException("Not a readable JSON file: $file");
        }

        return $value;
    }

    /** The website's content in the shape of the old CMS's data. */
    private function fromSite(array $site, string $time): array
    {
        $names = self::SCOPES;
        foreach ($site['works'] ?? [] as $work) {
            $names = array_values(array_unique(array_merge($names, $work['scope'] ?? [])));
        }
        $scope = [];
        foreach ($names as $i => $name) {
            $scope[] = ['id' => sprintf('SC%02d', $i + 1), 'name' => $name, 'order' => $i + 1, 'status' => 'Active'];
        }
        $ids = array_column($scope, 'id', 'name');
        $value = fn (string $path) => preg_match('#^content/media/([a-f0-9]{16})\.\w+$#', $path, $m) ? $m[1] : $path;

        $works = $gallery = $clients = [];
        foreach ($site['works'] ?? [] as $i => $work) {
            $id = sprintf('W%03d', $i + 1);
            $works[] = [
                'id' => $id, 'order' => $i + 1, 'status' => 'Visible', 'updated_at' => $time, 'updated_by' => 'import',
                'scope' => implode(',', array_map(fn ($name) => $ids[$name], $work['scope'] ?? [])),
                'cover' => $value($work['cover'] ?? ''), 'featured' => ! empty($work['featured']),
            ] + array_intersect_key($work, array_flip(['title', 'slug', 'client', 'year', 'info', 'result']));
            foreach ($work['gallery'] ?? [] as $n => $picture) {
                $gallery[] = ['id' => sprintf('G%03d', count($gallery) + 1), 'work_id' => $id, 'image' => $value($picture['image']), 'width' => $picture['width'], 'order' => $n + 1];
            }
        }
        foreach ($site['clients'] ?? [] as $i => $client) {
            $clients[] = ['id' => sprintf('C%03d', $i + 1), 'name' => $client['name'], 'logo' => $value($client['logo']), 'order' => $i + 1, 'updated_at' => $time, 'updated_by' => 'import'];
        }

        return compact('scope', 'works', 'gallery', 'clients') + ['changes' => [], 'publishes' => []];
    }

    private function hasNewerEdits(array $source): bool
    {
        $latest = collect($source['changes'])->max(fn ($c) => $this->time($c['time']));
        $newChange = Change::query()->when($latest, fn ($query) => $query->where('time', '>', $latest))->exists();
        $known = array_column($source['publishes'], 'id') ?: ['P001'];

        return $newChange || Publish::whereNotIn('id', $known)->exists();
    }

    /** Where each upload's file is, and what it is for. Fails before anything is touched. */
    private function uploads(array $source, ?string $mediaDir, string $root): array
    {
        $logos = array_column($source['clients'], 'logo');
        $all = array_merge(array_column($source['works'], 'cover'), array_column($source['gallery'], 'image'), $logos);
        $out = [];
        foreach (array_unique($all) as $id) {
            if (! preg_match('/^[a-f0-9]{16}$/', (string) $id)) {
                continue;
            }
            $found = $mediaDir
                ? array_merge(glob("$mediaDir/$id") ?: [], glob("$mediaDir/$id.*") ?: [])
                : (glob("$root/content/media/$id.*") ?: []);
            if (! $found) {
                throw new CmsException("The file for upload $id is missing.");
            }
            $out[$id] = [$found[0], in_array($id, $logos, true) ? 'client' : 'work'];
        }

        return $out;
    }

    private function time(string $iso): string
    {
        return Carbon::parse($iso)->utc()->format('Y-m-d H:i:s.v');
    }

    private function rows(array $source): void
    {
        foreach ($source['scope'] as $row) {
            ScopeItem::create(['id' => $row['id'], 'name' => $row['name'], 'status' => $row['status'], 'sort' => $row['order']]);
        }
        $known = array_flip(array_column($source['scope'], 'id'));
        foreach ($source['works'] as $row) {
            $work = new Work([
                'id' => $row['id'], 'title' => $row['title'], 'slug' => $row['slug'], 'client' => (string) ($row['client'] ?? ''),
                'year' => (string) ($row['year'] ?? ''), 'info' => (string) ($row['info'] ?? ''), 'result' => (string) ($row['result'] ?? ''),
                'cover' => (string) ($row['cover'] ?? ''), 'featured' => (bool) $row['featured'], 'status' => $row['status'],
                'sort' => $row['order'], 'updated_by' => (string) ($row['updated_by'] ?? ''),
            ]);
            $work->timestamps = false;
            $work->setAttribute('created_at', $this->time($row['updated_at']));
            $work->setAttribute('updated_at', $this->time($row['updated_at']));
            $work->save();
            $picked = array_values(array_unique(array_filter(explode(',', (string) $row['scope']), fn ($id) => isset($known[$id]))));
            foreach ($picked as $i => $id) {
                $work->scopes()->attach($id, ['sort' => $i + 1]);
            }
        }
        foreach ($source['gallery'] as $row) {
            GalleryImage::create(['id' => $row['id'], 'work_id' => $row['work_id'], 'image' => $row['image'], 'width' => $row['width'], 'sort' => $row['order']]);
        }
        foreach ($source['clients'] as $row) {
            $client = new Client(['id' => $row['id'], 'name' => $row['name'], 'logo' => $row['logo'], 'sort' => $row['order'], 'updated_by' => (string) ($row['updated_by'] ?? '')]);
            $client->timestamps = false;
            $client->setAttribute('created_at', $this->time($row['updated_at']));
            $client->setAttribute('updated_at', $this->time($row['updated_at']));
            $client->save();
        }
        // Oldest first, so ids grow with time.
        foreach (collect($source['changes'])->reverse()->sortBy(fn ($c) => $this->time($c['time'])) as $row) {
            Change::create([
                'time' => $this->time($row['time']), 'by' => $row['by'], 'area' => $row['area'], 'item_id' => (string) ($row['item_id'] ?? ''),
                'item' => $row['item'], 'action' => $row['action'], 'detail' => (string) ($row['detail'] ?? ''),
            ]);
        }
        foreach ($source['publishes'] as $row) {
            Publish::create([
                'id' => $row['id'], 'time' => $this->time($row['time']), 'by' => $row['by'], 'summary' => (string) ($row['summary'] ?? ''),
                'result' => $row['result'], 'commit' => (string) ($row['commit'] ?? ''),
            ]);
        }
    }

    /** What the website shows today goes on the latest publish, with its uploads made public. */
    private function snapshot(array $source, array $site, string $root, string $siteFile): void
    {
        $public = function (string $path) use ($root): string {
            if (! preg_match('#^content/media/([a-f0-9]{16})\.\w+$#', $path, $m)) {
                if (str_starts_with($path, 'content/')) {
                    throw new CmsException("The website uses a picture the import can't carry over: $path");
                }

                return $path;
            }
            $media = Media::find($m[1]);
            if (! $media) {
                if (! is_file("$root/$path")) {
                    throw new CmsException("Picture not found: $path");
                }
                $media = $this->media->store(File::get("$root/$path"), str_ends_with($path, '.svg') ? 'client' : 'work', basename($path), $m[1]);
            }
            $this->media->makePublic($media);

            return 'media/'.$this->media->fileName($media);
        };
        foreach ($site['works'] as &$work) {
            $work['cover'] = $public((string) ($work['cover'] ?? ''));
            foreach ($work['gallery'] as &$picture) {
                $picture['image'] = $public($picture['image']);
            }
            unset($picture);
        }
        unset($work);
        foreach ($site['clients'] as &$client) {
            $client['logo'] = $public($client['logo']);
        }
        unset($client);

        $live = Publish::where('result', 'Live')->orderByDesc('time')->first()
            ?? new Publish([
                'id' => 'P001', 'time' => Carbon::createFromTimestamp(filemtime($siteFile), 'UTC'), 'by' => 'import',
                'summary' => 'Starting point: the website as it was when it moved here', 'result' => 'Live', 'commit' => '',
            ]);
        $live->snapshot = $site;
        $live->save();
    }
}
