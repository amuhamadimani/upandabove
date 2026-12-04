<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Changes happen one at a time, each all or nothing (the old CMS handled one call at a time). */
class WriteLock
{
    /** @param Closure|null $after runs once the change is saved, still before the next one starts */
    public function run(Closure $change, ?Closure $after = null): mixed
    {
        return Cache::lock('cms:write', 120)->block(15, function () use ($change, $after) {
            $value = DB::transaction($change);
            $after?->__invoke();

            return $value;
        });
    }
}
