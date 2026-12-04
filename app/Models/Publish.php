<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Publish extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['id', 'time', 'by', 'summary', 'result', 'commit', 'snapshot'];

    protected function casts(): array
    {
        return ['time' => 'datetime', 'snapshot' => 'array'];
    }
}
