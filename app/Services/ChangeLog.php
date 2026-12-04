<?php

namespace App\Services;

use App\Models\Change;

/** Every save is written down, which is how the CMS can say what is waiting to publish. */
class ChangeLog
{
    public function record(string $by, string $area, string $itemId, string $item, string $action, string $detail): void
    {
        Change::create(['time' => now(), 'by' => $by, 'area' => $area, 'item_id' => $itemId, 'item' => mb_substr($item, 0, 255), 'action' => $action, 'detail' => $detail]);
    }
}
