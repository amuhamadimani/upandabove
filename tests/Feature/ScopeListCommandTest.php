<?php

namespace Tests\Feature;

use App\Models\Change;
use App\Models\ScopeItem;
use App\Models\Work;

/** `cms:scope-list` puts the client's 17 scope categories in place of whatever list there was. */
class ScopeListCommandTest extends CmsTestCase
{
    private const NAMES = [
        'Brand Strategy & Positioning', 'Brand Communication Strategy', 'Marketing Comms Strategy & Planning',
        'Corporate Branding', 'Personal Branding', 'Campaign', 'Brand Experience & Events', 'Event Production & Operations',
        'Social Media Management', 'PR & Media Relations', 'Performance Marketing', 'Out-of-Home',
        'Brand Identity & Collaterals', 'Creative & Content Development', 'Photography', 'Videography', 'Web & Digital Experience',
    ];

    private function give(string $work, array $names): void
    {
        $ids = array_map(fn ($name) => ScopeItem::where('name', $name)->firstOrFail()->id, $names);
        Work::findOrFail($work)->scopes()->sync(array_combine($ids, array_map(fn ($i) => ['sort' => $i + 1], array_keys($ids))));
    }

    private function scopeOf(string $work): array
    {
        return Work::findOrFail($work)->scopes->pluck('name')->all();
    }

    private function names(): array
    {
        return ScopeItem::orderBy('sort')->pluck('name')->all();
    }

    public function test_the_list_becomes_the_seventeen_and_works_keep_what_still_exists(): void
    {
        $this->give('W001', ['Creative Design Solution', 'Out-of-Home', 'Event Operations', 'Event Production', 'Brand Experience', 'Event Concept', 'Brand Identity']);
        $this->give('W002', ['Event Operations', 'Brand Strategy & Positioning']);
        $logged = Change::count();

        $this->artisan('cms:scope-list', ['--force' => true])->assertSuccessful();

        $this->assertSame(self::NAMES, $this->names());
        $this->assertSame(17, ScopeItem::where('status', 'Active')->count());
        // Renamed and merged categories stay on the work, once, in the list's order; dropped ones go.
        $this->assertSame(['Brand Experience & Events', 'Event Production & Operations', 'Out-of-Home', 'Brand Identity & Collaterals'], $this->scopeOf('W001'));
        $this->assertSame(['Brand Strategy & Positioning', 'Event Production & Operations'], $this->scopeOf('W002'));
        $this->assertGreaterThan($logged, Change::count()); // so the CMS offers to publish
    }

    public function test_running_it_again_changes_nothing(): void
    {
        $this->artisan('cms:scope-list', ['--force' => true])->assertSuccessful();
        $before = [ScopeItem::orderBy('id')->get()->toArray(), Change::count()];

        $this->artisan('cms:scope-list', ['--force' => true])->assertSuccessful();

        $this->assertSame($before, [ScopeItem::orderBy('id')->get()->toArray(), Change::count()]);
    }

    public function test_it_asks_first(): void
    {
        $before = $this->names();

        $this->artisan('cms:scope-list')->expectsConfirmation('Replace the scope list? Works lose the categories that are not in the new list.', 'no')->assertFailed();

        $this->assertSame($before, $this->names());
    }
}
