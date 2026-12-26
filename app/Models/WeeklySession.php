<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WeeklySession extends Model
{
    // Controllers only pass validated or fixed values.
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

    public function activities() { return $this->hasMany(Activity::class); }
}
