<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class StudyClass extends Model
{
    public const WEEKS = 10;

    protected $guarded = ['id'];

    protected $hidden = ['meeting_url'];

    protected function casts(): array
    {
        return ['is_open' => 'boolean', 'enrolling' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::created(function (StudyClass $class) {
            for ($week = 1; $week <= self::WEEKS; $week++) {
                $class->weeks()->create(['week' => $week, 'held_on' => Carbon::parse($class->starts_on)->addWeeks($week - 1)->toDateString()]);
            }
        });
        // A new start day moves the weeks that have not been opened yet.
        static::updated(function (StudyClass $class) {
            if ($class->wasChanged('starts_on')) {
                $days = (int) Carbon::parse($class->getPrevious()['starts_on'])->diffInDays(Carbon::parse($class->starts_on));
                $class->weeks()->whereNull('activated_at')->whereNull('ended_at')->get()->each(fn ($w) => $w->update(['held_on' => Carbon::parse($w->held_on)->addDays($days)->toDateString()]));
            }
        });
    }

    public function weeks() { return $this->hasMany(ClassWeek::class)->orderBy('week'); }

    public function students() { return $this->belongsToMany(User::class); }

    public function teacher() { return $this->belongsTo(User::class, 'teacher_id'); }

    public function centre() { return $this->belongsTo(Centre::class); }

    /** Classes still on the way: open, and the last week not reached. */
    public function scopeUnderWay($query)
    {
        return $query->where('is_open', true)->whereHas('weeks', fn ($q) => $q->where('week', self::WEEKS)->whereNull('activated_at')->whereNull('ended_at'));
    }
}
