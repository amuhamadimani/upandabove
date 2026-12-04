<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** A CMS admin. All admins have the same rights; accounts are made by command, never by sign-up. */
class User extends Authenticatable
{
    use HasFactory;

    /** What a username may be. Sign-in and cms:user use the same rule. */
    public const NAME_PATTERN = '/^[a-z0-9._-]{3,32}$/D';

    protected $fillable = ['username', 'password'];

    protected $hidden = ['password'];

    protected $rememberTokenName = ''; // sign-ins are not remembered past the session

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }
}
