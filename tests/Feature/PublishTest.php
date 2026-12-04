<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Publish;
use Illuminate\Support\Facades\Storage;

class PublishTest extends CmsTestCase
{
    private function rename(string $id, string $title): array
    {
        $this->completeImported($id);
        $work = $this->work($this->ok('getData'), $id);

        return $this->ok('saveWork', $this->asInput($work, ['title' => $title, 'gallery' => $this->galleryOf($id)]))['data'];
    }

    private function galleryOf(string $id): array
    {
        return collect($this->ok('getData')['gallery'])->where('work_id', $id)->values()->all();
    }

    private function live(): array
    {
        return Publish::orderByDesc('time')->orderByDesc('id')->first()->snapshot;
    }

    public function test_publishing_shows_the_edit_on_the_website_at_once(): void
    {
        $this->get('/work.html')->assertSee('Butter Baby');
        $this->rename('W002', 'Butter *Biscuit*');
        $this->get('/work.html')->assertDontSee('Butter Biscuit'); // a draft until someone publishes

        $data = $this->ok('publish')['data'];

        $this->get('/work.html')->assertSee('Butter Biscuit');
        $this->get('/works/butter-baby.html')->assertSee('<span class="hl">Biscuit</span>', false);
        $this->assertSame([], $data['pending']);
        $this->assertSame(['P002', 'Live', 'dewi', 'Butter Biscuit edited', 'live'], array_map(fn ($k) => $data['publishes'][0][$k], ['id', 'result', 'by', 'summary', 'commit']));
        $this->assertSame('P002', $data['lastPublish']['id']);
        $this->assertArrayNotHasKey('snapshot', $data['publishes'][0]);
    }

    public function test_nothing_waiting_is_refused(): void
    {
        $this->refused('/Nothing is waiting to publish/', 'publish');
        $this->assertSame(1, Publish::count());
    }

    public function test_the_content_has_the_same_shape_as_the_old_site_file(): void
    {
        $this->rename('W001', 'Changed');
        $this->ok('publish');

        $old = json_decode(file_get_contents(base_path('tests/fixtures/site-content.json')), true);
        $new = $this->live();
        $this->assertEqualsCanonicalizing(array_keys($old['works'][0]), array_keys($new['works'][0]));
        $old['works'][0]['title'] = 'Changed';
        $this->assertEquals($old, $new);
        $this->assertSame('2025', $new['works'][0]['year']);
    }

    public function test_drafts_stay_off_and_the_order_is_kept(): void
    {
        $this->ok('saveWork', $this->filled(['title' => 'Hidden one', 'status' => 'Draft', 'featured' => true]));
        $this->ok('moveWork', 'W003', 'up');
        $this->ok('renameScope', 'SC01', 'Brand Strategy');

        $this->ok('publish');

        $this->assertSame(['TEST 2', 'Labinak', 'Butter Baby', 'Project 4'], array_column($this->live()['works'], 'title'));
        $this->assertSame('Brand Strategy', $this->live()['works'][0]['scope'][0]);
        $this->get('/works/hidden-one.html')->assertNotFound();
        $this->get('/')->assertDontSee('Hidden one');
    }

    public function test_nothing_had_changed(): void
    {
        $this->rename('W001', 'Other');
        $this->rename('W001', 'TEST 2');

        $data = $this->ok('publish')['data'];

        $this->assertSame('no change', $data['publishes'][0]['commit']);
        $this->assertSame([], $data['pending']);
    }

    public function test_pictures_become_public_and_leave_when_unused(): void
    {
        $picture = $this->upload();
        $logo = $this->upload('client', 'acme.svg', 'image/svg+xml', base64_encode(self::SVG));
        $unsaved = $this->upload();
        $work = $this->work($this->ok('getData'), 'W002');
        $this->ok('saveWork', $this->asInput($work, ['cover' => $picture]));
        $this->ok('addClient', 'Acme', $logo);
        Storage::disk('public_media')->assertMissing("$picture.webp"); // not before publishing

        $this->ok('publish');

        $this->assertSame("media/$picture.webp", $this->live()['works'][1]['cover']);
        $this->assertSame("media/$logo.svg", $this->live()['clients'][10]['logo']);
        Storage::disk('public_media')->assertExists(["$picture.webp", "$logo.svg"]);
        Storage::disk('public_media')->assertMissing("$unsaved.webp");
        Storage::disk('media')->assertExists("$unsaved.webp"); // a form may still be open
        $this->assertStringContainsString('sandbox', Storage::disk('public_media')->get('.htaccess'));

        $this->ok('saveWork', $this->asInput($work, ['cover' => 'assets/figma/banner.webp']));
        Storage::disk('public_media')->assertExists("$picture.webp"); // the live site still shows it
        $this->ok('publish');
        Storage::disk('public_media')->assertMissing("$picture.webp");
        Storage::disk('public_media')->assertExists(["$logo.svg", '.htaccess']);
    }

    public function test_a_missing_picture_stops_the_publish_and_the_change_keeps_waiting(): void
    {
        $picture = $this->upload();
        $this->ok('saveWork', $this->asInput($this->work($this->ok('getData'), 'W002'), ['cover' => $picture]));
        Storage::disk('media')->delete("$picture.webp");

        $this->refused('/missing from storage/', 'publish');

        $this->assertSame(1, Publish::count());
        $this->assertCount(1, $this->ok('getData')['pending']);
    }

    public function test_old_abandoned_uploads_are_tidied_at_publish(): void
    {
        $abandoned = $this->upload();
        $this->travel(25)->hours();
        $this->rename('W002', 'Tidy');

        $this->ok('publish');

        $this->assertNull(Media::find($abandoned));
    }

    public function test_each_publish_counts_only_what_came_after(): void
    {
        $this->rename('W002', 'First round');
        $this->ok('publish');
        $this->travel(1)->seconds();
        $data = $this->rename('W003', 'Second round');

        $this->assertSame(['Second round'], array_column($data['pending'], 'item'));
        $this->assertSame('Second round edited', $this->ok('publish')['data']['publishes'][0]['summary']);
        $this->assertSame(3, Publish::count());
    }
}
