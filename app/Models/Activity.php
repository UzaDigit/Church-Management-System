<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Activity extends Model
{
    // Controllers only pass validated or fixed values.
    protected $guarded = ['id'];

    protected $hidden = ['meeting_url'];

    protected function casts(): array
    {
        return ['month_only' => 'boolean', 'is_public' => 'boolean', 'cancelled' => 'boolean', 'paused' => 'boolean'];
    }

    public function weeklySession() { return $this->belongsTo(WeeklySession::class); }

    /** The class people enrol in for this programme. */
    public function studyClass() { return $this->belongsTo(StudyClass::class); }

    public function people() { return $this->belongsToMany(User::class)->withPivot('going', 'attended'); }

    /** The day it is over: month-only activities last until the month ends. */
    public function scopeUpcoming($query)
    {
        return $query->where('cancelled', false)->where(fn ($q) => $q
            ->where('starts_on', '>=', now()->toDateString())
            ->orWhere('ends_on', '>=', now()->toDateString())
            ->orWhere(fn ($q) => $q->where('month_only', true)->where('starts_on', '>=', now()->startOfMonth()->toDateString())));
    }
}
