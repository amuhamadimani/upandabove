<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** One line of the scope list. (Eloquent already uses the name "Scope".) */
class ScopeItem extends Model
{
    use HasFactory;

    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'scopes';

    protected $keyType = 'string';

    protected $fillable = ['id', 'name', 'status', 'sort'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }
}
