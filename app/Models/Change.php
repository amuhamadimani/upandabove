<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The log of saves: what is waiting to publish is read from here. */
class Change extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['time', 'by', 'area', 'item_id', 'item', 'action', 'detail'];

    protected function casts(): array
    {
        return ['time' => 'datetime'];
    }
}
