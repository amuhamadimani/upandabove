<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** The order of works, scope lines and logos: always 1, 2, 3 with no gaps. */
class Ordering
{
    /**
     * Swaps a row with its neighbour and returns it. At either end nothing moves.
     *
     * @param  class-string<Model>  $model
     */
    public function move(string $model, string $id, string $direction): Model
    {
        $rows = $model::query()->orderBy('sort')->orderBy('id')->get()->all();
        $i = array_search($id, array_map(fn (Model $row) => $row->getKey(), $rows), true);
        if ($i === false) {
            throw new CmsException('This item no longer exists.');
        }
        $moved = $rows[$i];
        $j = $direction === 'up' ? $i - 1 : $i + 1;
        if (isset($rows[$j])) {
            [$rows[$i], $rows[$j]] = [$rows[$j], $rows[$i]];
        }
        $this->number($rows);

        return $moved;
    }

    /** @param class-string<Model> $model */
    public function renumber(string $model): void
    {
        $this->number($model::query()->orderBy('sort')->orderBy('id')->get()->all());
    }

    private function number(array $rows): void
    {
        foreach ($rows as $i => $row) {
            // Straight to the table: moving something doesn't count as editing it.
            DB::table($row->getTable())->where('id', $row->getKey())->update(['sort' => $i + 1]);
        }
    }
}
