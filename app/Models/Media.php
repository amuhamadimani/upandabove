<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** One uploaded picture or video. The file sits in storage/app at `path`. */
class Media extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $table = 'media';

    protected $keyType = 'string';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['id', 'kind', 'mime', 'original_name', 'bytes', 'width', 'height', 'duration', 'path', 'created_at'];

    protected function casts(): array
    {
        return ['bytes' => 'integer', 'width' => 'integer', 'height' => 'integer', 'duration' => 'float'];
    }
}
