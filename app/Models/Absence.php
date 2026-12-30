<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** "I will not attend": one member, one event or one lesson of a class, and why. Read by leaders only. */
class Absence extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array { return ['seen_at' => 'datetime']; }

    public function user() { return $this->belongsTo(User::class); }

    public function activity() { return $this->belongsTo(Activity::class); }

    public function week() { return $this->belongsTo(ClassWeek::class, 'class_week_id'); }

    public function day(): string { return $this->activity?->starts_on ?? $this->week->held_on; }

    /** The last day on which it can still be changed. */
    public function last(): string
    {
        $a = $this->activity;

        return $a?->month_only ? date('Y-m-t', strtotime($a->starts_on)) : ($a?->ends_on ?? $this->day());
    }

    /** Those this person may read: all of them for whoever takes attendance, and the lessons they teach for a teacher. */
    public function scopeReadBy(Builder $q, User $user): Builder
    {
        return $user->takesAttendance() ? $q : $q->whereHas('week', fn ($q) => $q->where('teacher_id', $user->id)->orWhereHas('studyClass', fn ($q) => $q->where('teacher_id', $user->id)));
    }

    /** On a day of this span. */
    public function scopeBetween(Builder $q, string $from, string $to): Builder
    {
        return $q->where(fn ($q) => $q->whereHas('activity', fn ($q) => $q->where('cancelled', false)->whereBetween('starts_on', [$from, $to]))->orWhereHas('week', fn ($q) => $q->whereBetween('held_on', [$from, $to])));
    }

    public static function mayRead(User $user): bool
    {
        return $user->takesAttendance() || ($user->isActive() && (StudyClass::where('teacher_id', $user->id)->exists() || ClassWeek::where('teacher_id', $user->id)->exists()));
    }
}
