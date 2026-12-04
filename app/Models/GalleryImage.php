<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GalleryImage extends Model
{
    use HasFactory;

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'work_id', 'image', 'width', 'sort'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    public function work(): BelongsTo
    {
        return $this->belongsTo(Work::class);
    }
}
