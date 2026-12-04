<?php

namespace Tests\Feature;

use App\Models\Change;
use App\Models\Client;
use App\Models\GalleryImage;
use App\Models\Media;
use App\Models\Publish;
use App\Models\ScopeItem;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    private const PHOTO = '0123456789abcdef';

    private const LOGO = 'fedcba9876543210';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('media');
        Storage::fake('public_media');
        $this->dir = sys_get_temp_dir().'/cms-import-'.bin2hex(random_bytes(4));
        File::makeDirectory("{$this->dir}/media", recursive: true);
        File::makeDirectory("{$this->dir}/site/content/media", recursive: true);

        $this->writeData($this->export());
        File::put("{$this->dir}/media/".self::PHOTO, $this->png(3000, 20));
        File::put("{$this->dir}/media/".self::LOGO, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 4 4"/>');
        File::put("{$this->dir}/site/content/media/".self::PHOTO.'.png', $this->png(3000, 20));
        File::put("{$this->dir}/site/content/site.json", json_encode($this->site()));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function png(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagepng($image);

        return ob_get_clean();
    }

    private function writeData(array $data): void
    {
        File::put("{$this->dir}/data.json", json_encode($data));
    }

    /** The shape the old CMS answers `getData` with. */
    private function export(): array
    {
        $work = fn (string $id, string $title, string $status, int $order, string $cover) => [
            'id' => $id, 'title' => $title, 'slug' => strtolower($title), 'client' => 'Mahala', 'year' => 2025,
            'info' => "line one\nline two", 'scope' => 'SC02,SC01', 'result' => '', 'cover' => $cover,
            'status' => $status, 'featured' => true, 'order' => $order,
            'updated_at' => '2026-11-20T08:00:00.123Z', 'updated_by' => 'dewi',
        ];

        return ['value' => [
            'scope' => [
                ['id' => 'SC01', 'name' => 'Brand Identity', 'order' => 2, 'status' => 'Active'],
                ['id' => 'SC02', 'name' => 'Event Concept', 'order' => 1, 'status' => 'Hidden'],
            ],
            'works' => [
                $work('W002', 'Second', 'Draft', 2, 'assets/figma/banner.webp'),
                $work('W007', 'First', 'Visible', 1, self::PHOTO),
            ],
            'gallery' => [['id' => 'G004', 'work_id' => 'W007', 'image' => self::PHOTO, 'width' => 'Narrow', 'order' => 1]],
            'clients' => [['id' => 'C003', 'name' => 'Orbit', 'logo' => self::LOGO, 'order' => 1, 'updated_at' => '2026-11-20T08:00:00.000Z', 'updated_by' => 'dewi']],
            'changes' => [
                ['time' => '2026-11-21T09:00:00.500Z', 'by' => 'dewi', 'area' => 'Works', 'item' => 'Second', 'action' => 'Created', 'detail' => 'New work', 'item_id' => 'W002'],
                ['time' => '2026-11-20T08:00:00.123Z', 'by' => 'dewi', 'area' => 'Works', 'item' => 'First', 'action' => 'Edited', 'detail' => 'Title changed', 'item_id' => 'W007'],
            ],
            'publishes' => [
                ['id' => 'P002', 'time' => '2026-11-20T09:00:00.000Z', 'by' => 'dewi', 'summary' => 'First edited', 'result' => 'Live', 'commit' => 'abc123'],
                ['id' => 'P001', 'time' => '2026-11-01T09:00:00.000Z', 'by' => 'dewi', 'summary' => 'Starting point', 'result' => 'Live', 'commit' => ''],
            ],
        ]];
    }

    private function site(): array
    {
        return [
            'works' => [[
                'title' => '*First* work', 'slug' => 'first', 'client' => 'Mahala', 'year' => '2025', 'info' => '', 'scope' => ['Event Concept', 'Something New'],
                'result' => '', 'cover' => 'content/media/'.self::PHOTO.'.png', 'featured' => true,
                'gallery' => [['image' => 'assets/images/sofa.webp', 'width' => 'Narrow']],
            ]],
            'clients' => [['name' => 'Orbit', 'logo' => 'assets/clients/orbit.svg']],
        ];
    }

    private function import(array $options = []): int
    {
        return $this->artisan('cms:import', $options + [
            'data' => "{$this->dir}/data.json",
            'media' => "{$this->dir}/media",
            '--site' => "{$this->dir}/site/content/site.json",
        ])->run();
    }

    private function everything(): array
    {
        return collect(['works', 'scopes', 'work_scope', 'gallery_images', 'clients', 'media', 'changes', 'publishes'])
            ->mapWithKeys(fn ($table) => [$table => DB::table($table)->get()->map(function ($row) {
                unset($row->created_at);
                if (isset($row->id) && is_int($row->id)) {
                    unset($row->id);
                }

                return (array) $row;
            })->all()])->all();
    }

    public function test_it_keeps_ids_order_and_history(): void
    {
        $this->assertSame(0, $this->import());

        $this->assertSame(['W007', 'W002'], Work::orderBy('sort')->pluck('id')->all());
        $this->assertSame(['SC02', 'SC01'], Work::find('W007')->scopes->pluck('id')->all());
        $this->assertSame(['SC02', 'SC01'], ScopeItem::orderBy('sort')->pluck('id')->all());
        $this->assertSame('Hidden', ScopeItem::find('SC02')->status);
        $this->assertSame('2025', Work::find('W007')->year);
        $this->assertSame('2026-11-20 08:00:00.123', DB::table('works')->where('id', 'W007')->value('updated_at'));
        $this->assertSame('G004', GalleryImage::sole()->id);
        $this->assertSame('C003', Client::sole()->id);
        $this->assertSame(['First', 'Second'], Change::orderBy('id')->pluck('item')->all());
        $this->assertSame(['P001', 'P002'], Publish::orderBy('id')->pluck('id')->all());
    }

    public function test_it_stores_the_uploads(): void
    {
        $this->import();

        $photo = Media::find(self::PHOTO);
        $this->assertSame(['work', 'image/webp', 2400, 16, 'media/'.self::PHOTO.'.webp'], [$photo->kind, $photo->mime, $photo->width, $photo->height, $photo->path]);
        $logo = Media::find(self::LOGO);
        $this->assertSame(['client', 'image/svg+xml'], [$logo->kind, $logo->mime]);
        Storage::disk('media')->assertExists([self::PHOTO.'.webp', self::LOGO.'.svg']);
    }

    public function test_drafts_stay_drafts(): void
    {
        $this->import();

        $this->assertSame('Draft', Work::find('W002')->status);
        $this->assertSame('Visible', Work::find('W007')->status);
    }

    public function test_the_live_website_content_goes_on_the_latest_publish(): void
    {
        $this->import();

        $this->assertNull(Publish::find('P001')->snapshot);
        $snapshot = Publish::find('P002')->snapshot;
        $this->assertSame('media/'.self::PHOTO.'.webp', $snapshot['works'][0]['cover']);
        $this->assertSame('assets/images/sofa.webp', $snapshot['works'][0]['gallery'][0]['image']);
        $this->assertSame(['Event Concept', 'Something New'], $snapshot['works'][0]['scope']);
        Storage::disk('public_media')->assertExists(self::PHOTO.'.webp');
    }

    public function test_running_it_again_changes_nothing(): void
    {
        $this->import();
        $first = $this->everything();

        $this->assertSame(0, $this->import());

        $this->assertEquals($first, $this->everything());
    }

    public function test_a_broken_file_changes_nothing(): void
    {
        $this->import();
        $first = $this->everything();
        $data = $this->export();
        $data['value']['works'][1]['title'] = 'Changed';
        $data['value']['gallery'][0]['work_id'] = 'W999'; // points at a work that isn't there
        $this->writeData($data);

        $this->assertSame(1, $this->import());
        $this->assertEquals($first, $this->everything());

        File::put("{$this->dir}/data.json", '{"value": {');
        $this->assertSame(1, $this->import());
        $this->assertEquals($first, $this->everything());
    }

    public function test_a_missing_upload_stops_the_import(): void
    {
        File::delete("{$this->dir}/media/".self::LOGO);

        $this->assertSame(1, $this->import());
        $this->assertSame(0, Work::count());
    }

    public function test_it_does_not_overwrite_newer_edits_unless_forced(): void
    {
        $this->import();
        Change::create(['time' => now(), 'by' => 'dewi', 'area' => 'Works', 'item_id' => 'W007', 'item' => 'First', 'action' => 'Edited', 'detail' => '']);
        Work::find('W007')->update(['title' => 'Edited here']);

        $this->assertSame(1, $this->import());
        $this->assertSame('Edited here', Work::find('W007')->title);

        $this->assertSame(0, $this->import(['--force' => true]));
        $this->assertSame('First', Work::find('W007')->title);
    }

    public function test_without_an_export_the_website_content_fills_the_cms(): void
    {
        $this->assertSame(0, $this->artisan('cms:import', ['--site' => "{$this->dir}/site/content/site.json"])->run());

        $work = Work::sole();
        $this->assertSame(['W001', '*First* work', 'Visible', self::PHOTO], [$work->id, $work->title, $work->status, $work->cover]);
        $this->assertSame(['Event Concept', 'Something New'], $work->scopes->pluck('name')->all());
        $this->assertSame(10, ScopeItem::count()); // the nine standard lines and the new one
        $this->assertSame('SC01', ScopeItem::where('name', 'Brand Strategy & Positioning')->value('id'));
        $this->assertSame(['G001', 'assets/images/sofa.webp', 'Narrow'], [GalleryImage::sole()->id, GalleryImage::sole()->image, GalleryImage::sole()->width]);
        $this->assertSame(['C001', 'assets/clients/orbit.svg'], [Client::sole()->id, Client::sole()->logo]);
        $this->assertSame('Live', Publish::sole()->result);
        $this->assertSame(0, Change::count());

        $first = $this->everything();
        $this->assertSame(0, $this->artisan('cms:import', ['--site' => "{$this->dir}/site/content/site.json"])->run());
        $this->assertEquals($first, $this->everything());
    }
}
