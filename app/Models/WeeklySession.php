<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WeeklySession extends Model
{
    // Controllers only pass validated or fixed values.
    protected $guarded = ['id'];

    protected $hidden = ['meeting_url'];

    protected function casts(): array
    {
        return ['weekday' => 'integer', 'is_open' => 'boolean'];
    }

    public function scopeRunning($query) { return $query->where('is_open', true)->orderBy('weekday')->orderBy('start_time'); }

    public function activities() { return $this->hasMany(Activity::class); }
}
