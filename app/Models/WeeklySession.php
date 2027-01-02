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
        return ['weekday' => 'integer', 'topic_from' => 'integer', 'is_open' => 'boolean', 'removed' => 'boolean'];
    }

    public function scopeRunning($query) { return $query->where('is_open', true)->orderBy('weekday')->orderBy('start_time'); }

    /** Those an administrator sees: on, or switched off for now. */
    public function scopeKept($query) { return $query->where('removed', false)->orderByDesc('is_open')->orderBy('weekday')->orderBy('start_time'); }

    public function activities() { return $this->hasMany(Activity::class); }
}
