<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    use Concerns\CanBeSuspended;

    // Controllers only pass validated or fixed values.
    protected $guarded = ['id'];

    public function user() { return $this->belongsTo(User::class); }
}
