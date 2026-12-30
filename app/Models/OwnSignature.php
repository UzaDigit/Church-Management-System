<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The signature a person keeps for the next report (base64 of a PNG, encrypted). Never sent to anyone else. */
class OwnSignature extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['image'];

    protected function casts(): array { return ['image' => 'encrypted']; }
}
