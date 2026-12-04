<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Work extends Model
{
    use HasFactory;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['id', 'title', 'slug', 'client', 'year', 'info', 'result', 'link_url', 'link_label', 'cover', 'featured', 'status', 'sort', 'updated_by', 'updated_at'];

    protected function casts(): array
    {
        return ['featured' => 'boolean', 'sort' => 'integer'];
    }

    public function scopes(): BelongsToMany
    {
        return $this->belongsToMany(ScopeItem::class, 'work_scope', 'work_id', 'scope_id')
            ->withPivot('sort')->orderByPivot('sort');
    }

    public function gallery(): HasMany
    {
        return $this->hasMany(GalleryImage::class)->orderBy('sort');
    }
}
