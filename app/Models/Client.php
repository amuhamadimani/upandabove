<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** A client logo in the "Seen & Trusted" marquee. */
class Client extends Model
{
    use HasFactory;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['id', 'name', 'logo', 'sort', 'updated_by', 'updated_at'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }
}
