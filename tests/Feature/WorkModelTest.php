<?php

namespace Tests\Feature;

use App\Models\GalleryImage;
use App\Models\Media;
use App\Models\ScopeItem;
use App\Models\Work;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_scope_comes_back_in_the_order_it_was_picked(): void
    {
        $work = Work::factory()->create();
        [$a, $b, $c] = ScopeItem::factory()->count(3)->create()->all();
        $work->scopes()->attach([$a->id => ['sort' => 3], $b->id => ['sort' => 1], $c->id => ['sort' => 2]]);

        $this->assertSame([$b->id, $c->id, $a->id], $work->scopes->pluck('id')->all());
    }

    public function test_gallery_comes_back_in_order(): void
    {
        $work = Work::factory()->create();
        $second = GalleryImage::factory()->for($work)->create(['sort' => 2]);
        $first = GalleryImage::factory()->for($work)->create(['sort' => 1]);

        $this->assertSame([$first->id, $second->id], $work->gallery->pluck('id')->all());
    }

    public function test_two_works_cannot_share_a_web_address(): void
    {
        Work::factory()->create(['slug' => 'same']);

        $this->expectException(UniqueConstraintViolationException::class);
        Work::factory()->create(['slug' => 'same']);
    }

    public function test_deleting_a_work_removes_its_gallery_rows_but_not_the_pictures(): void
    {
        $picture = Media::factory()->create();
        $work = Work::factory()->create(['cover' => $picture->id]);
        GalleryImage::factory()->for($work)->create(['image' => $picture->id]);
        $work->scopes()->attach(ScopeItem::factory()->create()->id, ['sort' => 1]);

        $work->delete();

        $this->assertDatabaseCount('gallery_images', 0);
        $this->assertDatabaseCount('work_scope', 0);
        $this->assertDatabaseCount('scopes', 1);
        $this->assertDatabaseHas('media', ['id' => $picture->id]);
    }

    public function test_no_model_accepts_every_field(): void
    {
        $models = glob(app_path('Models/*.php'));
        $this->assertNotEmpty($models);

        foreach ($models as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            $this->assertNotEmpty((new $class)->getFillable(), "$class needs a \$fillable list");
        }
    }
}
