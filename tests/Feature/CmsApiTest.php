<?php

namespace Tests\Feature;

use App\Models\Change;
use App\Models\Work;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/** Ported from the old Worker's api.test.mjs. Publishing is in PublishTest. */
class CmsApiTest extends CmsTestCase
{
    public function test_it_starts_with_todays_website(): void
    {
        $data = $this->ok('getData');

        $this->assertCount(4, $data['works']);
        $this->assertCount(10, $data['clients']);
        $this->assertCount(10, $data['gallery']);
        $this->assertCount(9, $data['scope']);
        $this->assertSame([], $data['pending']);
        $this->assertSame('dewi', $data['me']);
        $this->assertTrue($data['canSignOut']);
        $this->assertTrue($data['publishConnected']);
        $this->assertSame('/', $data['siteBase']);
    }

    public function test_only_json_posts_are_accepted(): void
    {
        $this->get('/admin/api/getData')->assertStatus(405);
        $this->call('POST', '/admin/api/getData', server: ['CONTENT_TYPE' => 'text/plain'], content: '{}')->assertStatus(415);
        $this->call('POST', '/admin/api/getData', server: ['CONTENT_TYPE' => 'application/json'], content: '{"args":')->assertStatus(400);
    }

    public function test_only_the_listed_actions_can_be_called(): void
    {
        foreach (['read', 'load', 'constructor', 'dropUnused', 'run', 'getdata'] as $action) {
            $this->refused('/Unknown action/', $action);
        }
        $this->get('/admin/img/..%2F..%2Fetc')->assertNotFound();
    }

    public function test_arguments_of_the_wrong_kind_are_refused_politely(): void
    {
        $this->refused('/./', 'saveWork', 'not a work');
        $this->refused('/./', 'saveWork', ['title' => ['an', 'array']]);
        $this->refused('/255/', 'saveWork', ['title' => str_repeat('a', 256)]);
        $this->refused('/./', 'addScope', ['x']);
        $this->refused('/./', 'deleteWork');
        $this->refused('/255/', 'addClient', str_repeat('a', 256), 'assets/clients/orbit.svg');
    }

    public function test_an_edit_is_saved_and_waits_to_publish(): void
    {
        $this->completeImported('W002');
        $work = $this->work($this->ok('getData'), 'W002');

        $data = $this->ok('saveWork', $this->asInput($work, ['title' => 'Butter *Baby*']))['data'];

        $this->assertCount(1, $data['pending']);
        $this->assertSame('Butter Baby', $data['pending'][0]['item']);
        $this->assertSame('Edited', $data['pending'][0]['action']);
        $this->assertSame('Title changed', $data['pending'][0]['detail']);
        $this->assertSame('Butter *Baby*', $this->work($data, 'W002')['title']);
        $this->assertSame('dewi', $this->work($data, 'W002')['updated_by']);
    }

    public function test_saving_without_a_change_logs_nothing(): void
    {
        $work = $this->work($this->ok('getData'), 'W001');
        $gallery = collect($this->ok('getData')['gallery'])->where('work_id', 'W001')->values()->all();

        $data = $this->ok('saveWork', $this->asInput($work, ['gallery' => $gallery]))['data'];

        $this->assertSame([], $data['pending']);
        $this->assertSame(array_column($gallery, 'id'), collect($data['gallery'])->where('work_id', 'W001')->pluck('id')->all());
    }

    public function test_every_changed_field_is_named(): void
    {
        $this->completeImported('W002');
        $work = $this->work($this->ok('getData'), 'W002');

        $data = $this->ok('saveWork', $this->asInput($work, [
            'client' => 'New', 'year' => '2024', 'scope' => ['SC01'], 'status' => 'Draft', 'featured' => false,
            'gallery' => [['image' => 'assets/images/sofa.webp', 'width' => 'Narrow']],
        ]))['data'];

        $this->assertSame('Client, Year, Scope, Visibility, Home page, Gallery changed', $data['pending'][0]['detail']);
        $this->assertSame(2024, $this->work($data, 'W002')['year']);
        $this->assertSame('SC01', $this->work($data, 'W002')['scope']);
    }

    public function test_bad_works_are_refused_and_change_nothing(): void
    {
        $work = $this->asInput($this->work($this->ok('getData'), 'W002'));
        $this->ok('saveWork', ['title' => 'Butter *Baby*'] + $work);
        $before = $this->ok('getData');

        $this->refused('/required fields: Title\./', 'saveWork', ['title' => '  '] + $work);
        $eleven = array_map(fn ($i) => ['image' => "assets/x$i.webp", 'width' => 'Wide'], range(1, 11));
        $this->refused('/at most/', 'saveWork', ['gallery' => $eleven] + $work);
        foreach (['../../secret', 'https://evil.example/x.png', 'assets/../.env'] as $cover) {
            $this->refused('/not recognised/', 'saveWork', ['cover' => $cover] + $work);
        }
        $this->refused('/not recognised/', 'saveWork', ['gallery' => [['image' => 'javascript:alert(1)']]] + $work);
        $this->refused('/no longer exists/', 'saveWork', ['id' => 'W999'] + $work);

        $this->assertSame($before, $this->ok('getData'));
    }

    public function test_a_new_work_gets_its_web_address_and_id(): void
    {
        $id = $this->upload();
        $result = $this->ok('saveWork', [
            'title' => 'New *Case*', 'scope' => ['SC01', 'SC99'], 'cover' => $id, 'client' => 'Acme', 'info' => 'Made it.', 'year' => '2026', 'status' => 'Visible', 'featured' => true,
            'gallery' => [['image' => $id, 'width' => 'Wide'], ['image' => 'assets/images/sofa.webp', 'width' => 'Narrow'], ['image' => '']],
        ]);

        $new = $this->work($result['data'], $result['id']);
        $this->assertSame(['W005', 'new-case', 5, 'SC01'], [$new['id'], $new['slug'], $new['order'], $new['scope']]);
        $this->assertSame(['G011', 'G012'], collect($result['data']['gallery'])->where('work_id', 'W005')->pluck('id')->values()->all());
        $this->assertSame('Created', $result['data']['pending'][0]['action']);

        $second = $this->ok('saveWork', $this->filled(['title' => 'New Case', 'status' => 'Draft']));
        $this->assertSame('new-case-2', $this->work($second['data'], $second['id'])['slug']);
        $this->assertSame('Draft', $this->work($second['data'], $second['id'])['status']);
    }

    public function test_web_addresses_are_made_safe(): void
    {
        $made = fn (array $input) => $this->work(($r = $this->ok('saveWork', $this->filled($input)))['data'], $r['id'])['slug'];

        $this->assertSame('iffina-plus-cafe-co', $made(['title' => '*IFFINA+*  Café & Co!']));
        $this->assertSame('my-address', $made(['title' => 'Anything', 'slug' => ' My Address ']));
        $this->assertSame('work', $made(['title' => '日本']));
    }

    public function test_deleting_and_moving_works_renumbers_them(): void
    {
        $data = $this->ok('moveWork', 'W002', 'up')['data'];
        $this->assertSame(['W002', 'W001', 'W003', 'W004'], array_column($data['works'], 'id'));
        $this->assertSame('Butter Baby moved up', $data['changes'][0]['detail']);
        $data = $this->ok('moveWork', 'W002', 'up')['data']; // already first
        $this->assertSame('W002', $data['works'][0]['id']);

        $data = $this->ok('deleteWork', 'W001')['data'];
        $this->assertSame([1, 2, 3], array_column($data['works'], 'order'));
        $this->assertSame([], array_values(array_filter($data['gallery'], fn ($g) => $g['work_id'] === 'W001')));
        $this->refused('/no longer exists/', 'deleteWork', 'W001');
        $this->refused('/no longer exists/', 'moveWork', 'W001', 'up');
    }

    public function test_the_scope_list(): void
    {
        $this->refused('/used by 1 work\. Hide it instead/', 'deleteScope', 'SC01');
        $this->refused('/already in the list/', 'addScope', 'brand identity');
        $this->refused('/Give it a name/', 'addScope', '  ');

        $data = $this->ok('addScope', 'Packaging')['data'];
        $this->assertSame(['SC10', 'Active', 10], [end($data['scope'])['id'], end($data['scope'])['status'], end($data['scope'])['order']]);
        $data = $this->ok('renameScope', 'SC10', 'Packaging design')['data'];
        $this->assertSame('Renamed from "Packaging"', $data['changes'][0]['detail']);
        $this->refused('/already in the list/', 'renameScope', 'SC10', 'Brand Identity');
        $data = $this->ok('setScopeStatus', 'SC10', 'Hidden')['data'];
        $this->assertSame('Hidden', end($data['scope'])['status']);
        $data = $this->ok('moveScope', 'SC10', 'up')['data'];
        $this->assertSame('SC10', $data['scope'][8]['id']);
        $data = $this->ok('deleteScope', 'SC10')['data'];
        $this->assertCount(9, $data['scope']);
        $this->refused('/no longer exists/', 'renameScope', 'SC10', 'x');
    }

    public function test_client_logos(): void
    {
        $logo = $this->upload('client', 'acme.svg', 'image/svg+xml', base64_encode(self::SVG));
        $this->refused('/needs a client name/', 'addClient', ' ', $logo);
        $this->refused('/Upload the logo file first/', 'addClient', 'Acme', '');
        $this->refused('/not recognised/', 'addClient', 'Acme', '../x.svg');
        $this->refused('/no longer stored/', 'addClient', 'Acme', '0123456789abcdef');

        $data = $this->ok('addClient', 'Acme', $logo)['data'];
        $this->assertCount(11, $data['clients']);
        $data = $this->ok('renameClient', 'C011', 'Acme Co')['data'];
        $this->assertSame('Acme Co', end($data['clients'])['name']);
        $data = $this->ok('moveClient', 'C011', 'up')['data'];
        $this->assertSame('C011', $data['clients'][9]['id']);
        $data = $this->ok('deleteClient', 'C011')['data'];
        $this->assertCount(10, $data['clients']);
    }

    public function test_works_made_and_deleted_again_never_count_as_waiting(): void
    {
        $id = $this->ok('saveWork', $this->filled(['title' => 'Short lived']))['id'];

        $data = $this->ok('deleteWork', $id)['data'];

        $this->assertSame([], $data['pending']);
    }

    public function test_an_upload_is_stored_and_served_sandboxed(): void
    {
        $upload = $this->ok('uploadImage', 'work', 'My Photo (1).png', 'image/png', self::PNG);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{16}$/', $upload['id']);
        $this->assertSame('My Photo _1_.png', $upload['name']);
        $response = $this->get("/admin/img/{$upload['id']}")->assertOk()
            ->assertHeader('Content-Type', 'image/webp')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('sandbox', $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->assertSame(0, Change::count()); // an upload counts only once something uses it
    }

    public function test_wrong_uploads_are_refused(): void
    {
        $this->refused('/JPG, PNG, WebP or SVG/', 'uploadImage', 'work', 'a.gif', 'image/gif', self::PNG);
        $this->refused('/SVG, PNG or WebP/', 'uploadImage', 'client', 'a.jpg', 'image/jpeg', self::PNG);
        $this->refused('/larger than 5 MB/', 'uploadImage', 'work', 'big.png', 'image/png', base64_encode(str_repeat("\0", 5 * 1024 * 1024 + 1)));
        $this->refused('/empty/', 'uploadImage', 'work', 'a.png', 'image/png', '');
        $this->refused('/Unknown upload/', 'uploadImage', 'other', 'a.png', 'image/png', self::PNG);
    }

    public function test_unused_uploads_are_deleted_and_used_ones_kept(): void
    {
        $stored = fn (string $id) => $this->get("/admin/img/$id")->status() === 200;
        [$a, $b, $c, $unsaved] = [$this->upload(), $this->upload(), $this->upload(), $this->upload()];
        $result = $this->ok('saveWork', $this->filled(['title' => 'Tidy', 'cover' => $a, 'gallery' => [['image' => $b, 'width' => 'Wide'], ['image' => $c, 'width' => 'Narrow']]]));
        $id = $result['id'];
        $this->assertTrue($stored($a) && $stored($b) && $stored($c) && $stored($unsaved));

        $tidy = $this->asInput($this->work($result['data'], $id), ['cover' => 'assets/figma/banner.webp', 'gallery' => [['image' => $b, 'width' => 'Wide']]]);
        $this->ok('saveWork', $tidy);
        $this->assertFalse($stored($a));
        $this->assertFalse($stored($c));
        $this->assertTrue($stored($b));
        Storage::disk('media')->assertMissing("$a.webp");
        $this->refused('/no longer stored/', 'saveWork', ['cover' => $a] + $tidy);

        $this->ok('deleteWork', $id);
        $this->assertFalse($stored($b));
        $this->assertTrue($stored($unsaved)); // a form may still be open
    }

    public function test_a_shared_upload_is_kept_while_something_uses_it(): void
    {
        $shared = $this->upload();
        $first = $this->ok('saveWork', $this->filled(['title' => 'Share one', 'cover' => $shared]))['id'];
        $this->ok('saveWork', $this->filled(['title' => 'Share two', 'cover' => $shared]));

        $this->ok('deleteWork', $first);

        $this->get("/admin/img/$shared")->assertOk();
    }

    public function test_removing_a_logo_deletes_its_file(): void
    {
        $logo = $this->upload('client', 'l.png');
        $data = $this->ok('addClient', 'Tmp', $logo)['data'];

        $this->ok('deleteClient', end($data['clients'])['id']);

        $this->get("/admin/img/$logo")->assertNotFound();
    }

    public function test_abandoned_uploads_go_after_a_day(): void
    {
        $abandoned = $this->upload();
        $used = $this->upload();
        $this->ok('saveWork', $this->filled(['title' => 'Keeps one', 'cover' => $used]));

        $this->travel(23)->hours();
        $this->artisan('cms:sweep')->assertExitCode(0);
        Storage::disk('media')->assertExists("$abandoned.webp");

        $this->travel(2)->hours();
        $this->artisan('cms:sweep')->assertExitCode(0);
        Storage::disk('media')->assertMissing("$abandoned.webp");
        Storage::disk('media')->assertExists("$used.webp");
    }

    public function test_saves_take_turns(): void
    {
        $free = null;
        Work::updating(function () use (&$free) {
            $free = Cache::lock('cms:write', 5)->get();
        });
        $work = $this->work($this->ok('getData'), 'W001');

        $this->ok('saveWork', $this->asInput($work, ['title' => 'Locked']));

        $this->assertFalse($free, 'the write lock was not held while saving');
        $this->assertTrue(Cache::lock('cms:write', 5)->get(), 'the write lock was not released');
    }

    public function test_an_unexpected_failure_says_nothing_changed(): void
    {
        Work::updating(fn () => throw new \RuntimeException('disk on fire: /secret/path'));
        $work = $this->work($this->ok('getData'), 'W001');

        $this->api('saveWork', $this->asInput($work, ['title' => 'Boom']))
            ->assertStatus(500)->assertExactJson(['error' => 'Something went wrong. Nothing was changed; try again.']);

        $this->assertSame('TEST 2', Work::find('W001')->title);
        $this->assertSame(0, Change::count());
    }
}
