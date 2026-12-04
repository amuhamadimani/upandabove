<?php

namespace App\Services;

use App\Models\ScopeItem;
use Illuminate\Support\Facades\DB;

/** The master list of scope lines that works pick from. */
class ScopeService
{
    public function __construct(private ChangeLog $log, private Ordering $ordering) {}

    public function add(string $name, string $me): void
    {
        $name = $this->uniqueName($name);
        $id = Cms::nextId(ScopeItem::pluck('id'), 'SC', 2);
        ScopeItem::create(['id' => $id, 'name' => $name, 'status' => 'Active', 'sort' => (int) ScopeItem::max('sort') + 1]);
        $this->log->record($me, 'Scope', $id, $name, 'Created', 'Added to the scope list');
    }

    public function rename(string $id, string $name, string $me): void
    {
        $item = $this->find($id);
        $name = $this->uniqueName($name, $id);
        if ($name === $item->name) {
            return;
        }
        $old = $item->name;
        $item->update(['name' => $name]);
        $this->log->record($me, 'Scope', $id, $name, 'Edited', "Renamed from \"$old\"");
    }

    public function setStatus(string $id, string $status, string $me): void
    {
        $item = $this->find($id);
        $item->update(['status' => $status === 'Hidden' ? 'Hidden' : 'Active']);
        $this->log->record($me, 'Scope', $id, $item->name, 'Edited', $item->status === 'Hidden' ? 'Hidden from new picks' : 'Shown again');
    }

    public function move(string $id, string $direction, string $me): void
    {
        $item = $this->ordering->move(ScopeItem::class, $id, $direction);
        $this->log->record($me, 'Scope', 'order:scope', 'Scope order', 'Edited', "$item->name moved ".($direction === 'up' ? 'up' : 'down'));
    }

    /** Only a line nothing uses can go, so no work ever silently loses a line of its scope. */
    public function delete(string $id, string $me): void
    {
        $item = $this->find($id);
        $used = DB::table('work_scope')->where('scope_id', $id)->count();
        if ($used) {
            throw new CmsException("\"$item->name\" is used by $used work".($used === 1 ? '' : 's').'. Hide it instead.');
        }
        $item->delete();
        $this->ordering->renumber(ScopeItem::class);
        $this->log->record($me, 'Scope', $id, $item->name, 'Deleted', 'Removed from the scope list');
    }

    /**
     * Makes the list exactly $names, in that order. An old line named in $renames carries on under its
     * new name (several old lines may merge into one). Any other line is deleted and works lose it.
     * Running it again changes nothing.
     *
     * @param  list<string>  $names
     * @param  array<string, string>  $renames  old name => new name
     */
    public function replaceList(array $names, array $renames, string $me): void
    {
        $order = fn () => ScopeItem::orderBy('sort')->orderBy('id')->pluck('id')->all();
        $before = $order();

        foreach ($renames as $old => $new) {
            $from = ScopeItem::where('name', $old)->first();
            if (! $from) {
                continue;
            }
            $into = ScopeItem::where('name', $new)->first();
            if (! $into) {
                $this->rename($from->id, $new, $me);

                continue;
            }
            $have = DB::table('work_scope')->where('scope_id', $into->id)->pluck('work_id');
            DB::table('work_scope')->where('scope_id', $from->id)->whereNotIn('work_id', $have)->update(['scope_id' => $into->id]);
            $this->discard($from, "Merged into \"$into->name\"", $me);
        }

        foreach ($names as $name) {
            if (! ScopeItem::where('name', $name)->exists()) {
                $this->add($name, $me);
            }
        }
        foreach (ScopeItem::whereNotIn('name', $names)->get() as $item) {
            $this->discard($item, 'Removed from the scope list', $me);
        }
        foreach ($names as $i => $name) {
            ScopeItem::where('name', $name)->update(['sort' => $i + 1, 'status' => 'Active']);
        }
        $this->orderWorkScopes();

        $after = $order();
        // Did the lines that were already there change places?
        if (array_values(array_intersect($before, $after)) !== array_values(array_intersect($after, $before))) {
            $this->log->record($me, 'Scope', 'order:scope', 'Scope order', 'Edited', 'List reordered');
        }
    }

    /** Deletes a line even if works still use it. */
    private function discard(ScopeItem $item, string $why, string $me): void
    {
        DB::table('work_scope')->where('scope_id', $item->id)->delete();
        $item->delete();
        $this->log->record($me, 'Scope', $item->id, $item->name, 'Deleted', $why);
    }

    /** Every work prints its scope in the list's order. */
    private function orderWorkScopes(): void
    {
        $rows = DB::table('work_scope')->join('scopes', 'scopes.id', '=', 'work_scope.scope_id')
            ->orderBy('scopes.sort')->get(['work_id', 'scope_id'])->groupBy('work_id');
        foreach ($rows as $workId => $lines) {
            foreach ($lines->values() as $i => $line) {
                DB::table('work_scope')->where(['work_id' => $workId, 'scope_id' => $line->scope_id])->update(['sort' => $i + 1]);
            }
        }
    }

    private function find(string $id): ScopeItem
    {
        return ScopeItem::find($id) ?? throw new CmsException('This scope item no longer exists.');
    }

    private function uniqueName(string $name, ?string $exceptId = null): string
    {
        $name = Cms::clean($name);
        if ($name === '') {
            throw new CmsException('Give it a name.');
        }
        $taken = ScopeItem::where('id', '!=', $exceptId ?? '')->pluck('name')->contains(fn ($other) => mb_strtolower($other) === mb_strtolower($name));
        if ($taken) {
            throw new CmsException("\"$name\" is already in the list.");
        }

        return $name;
    }
}
