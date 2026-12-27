<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PrayerRequest extends Model
{
    use Concerns\CanBeSuspended;

    // Controllers only pass validated or fixed values.
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['answered' => 'boolean'];
    }

    public function user() { return $this->belongsTo(User::class); }

    public function praying() { return $this->belongsToMany(User::class); }
}
