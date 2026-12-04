<?php

namespace Tests\Feature;

use App\Models\GalleryImage;
use App\Models\User;
use App\Models\Work;
use App\Services\Importer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The CMS holding the website's content, used the way its screens use it: through /admin/api. */
abstract class CmsTestCase extends TestCase
{
    use RefreshDatabase;

    protected const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAADElEQVQI12OIc7oHAAKAAX+ky0gvAAAAAElFTkSuQmCC';

    protected const SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 4 4"/>';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('media');
        Storage::fake('public_media');
        app(Importer::class)->run(base_path('tests/fixtures/site-content.json'), null, null, false);
        $this->actingAs(User::factory()->create(['username' => 'dewi']));
    }

    protected function api(string $action, mixed ...$args): TestResponse
    {
        return $this->postJson("/admin/api/$action", ['args' => $args]);
    }

    /** A call that must work; returns its value. */
    protected function ok(string $action, mixed ...$args): array
    {
        $response = $this->api($action, ...$args);
        $this->assertSame(200, $response->status(), "$action: ".$response->json('error'));

        return $response->json('value');
    }

    /** A call that must be refused with a sentence matching $why. */
    protected function refused(string $why, string $action, mixed ...$args): void
    {
        $response = $this->api($action, ...$args);
        $this->assertSame(400, $response->status(), "$action should have been refused");
        $this->assertMatchesRegularExpression($why, $response->json('error'));
    }

    protected function upload(string $kind = 'work', string $name = 'a.png', string $type = 'image/png', ?string $base64 = null): string
    {
        return $this->ok('uploadImage', $kind, $name, $type, $base64 ?? self::PNG)['id'];
    }

    /**
     * A work as the editing screen sends it back. Some imported works lack a field a save requires:
     * those are filled in, as the person editing would have to.
     */
    protected function asInput(array $work, array $changes = []): array
    {
        $input = ['scope' => array_values(array_filter(explode(',', $work['scope'])))] + $work;
        foreach ($this->filled() as $field => $value) {
            if (empty($input[$field])) {
                $input[$field] = $value;
            }
        }

        return $changes + $input;
    }

    /** A new work with everything a save requires. */
    protected function filled(array $changes = []): array
    {
        return $changes + [
            'title' => 'Full', 'cover' => 'assets/images/sofa.webp', 'info' => 'What was done.', 'client' => 'Acme', 'scope' => ['SC01'],
            'gallery' => [['image' => 'assets/images/sofa.webp', 'width' => 'Wide']], 'status' => 'Visible',
        ];
    }

    /** Gives an imported work what it lacks to be saved, as if it had always had it (nothing is logged). */
    protected function completeImported(string $id): void
    {
        $work = Work::findOrFail($id);
        $work->info = $work->info ?: $this->filled()['info'];
        $work->save();
        if (! GalleryImage::where('work_id', $id)->exists()) {
            GalleryImage::create(['id' => 'G9'.substr($id, -2), 'work_id' => $id, 'sort' => 1] + $this->filled()['gallery'][0]);
        }
    }

    protected function work(array $data, string $id): array
    {
        return collect($data['works'])->firstWhere('id', $id);
    }
}
