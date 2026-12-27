<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Resource extends Model
{
    use Concerns\CanBeSuspended;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['week' => 'integer', 'part' => 'integer', 'for_class' => 'boolean', 'poster' => 'array'];
    }

    public function classWeeks() { return $this->belongsToMany(ClassWeek::class); }

    /** Class materials open only for those who teach the week, and its students once it is active. */
    public function opensFor(User $user): bool
    {
        return ! $this->for_class || $user->managesClasses() || $this->classWeeks()->with('studyClass')->get()
            ->contains(fn ($w) => $w->taughtBy($user) || ($w->isActive() && $w->studyClass->students()->whereKey($user->id)->exists()));
    }

    /** What the screens need to show and play it. */
    public function present(): array
    {
        return $this->only(['id', 'title', 'description', 'url', 'kind', 'file_name', 'file_size', 'for_class', 'series_id', 'part']) + [
            'youtube' => self::youtube($this->url), 'drive' => preg_match('~^https://drive\.google\.com/file/d/([\w-]{10,})~', (string) $this->url, $m) ? $m[1] : null,
            'file' => $this->file_key ? "/files/library/{$this->id}" : null, 'thumb' => $this->thumb ? "/files/library/{$this->id}/thumb?v=".$this->updated_at->timestamp : null,
            'thumb_en' => $this->thumb_en ? "/files/library/{$this->id}/thumb?l=en&v=".$this->updated_at->timestamp : null, 'poster' => $this->poster,
            'date' => $this->created_at->toDateString(),
        ];
    }

    public static function youtube(?string $url): ?string
    {
        return preg_match('~^https://(?:(?:www\.|m\.|music\.)?youtube\.com/(?:watch\?(?:[^#]*&)?v=|shorts/|live/|embed/)|youtu\.be/)([\w-]{11})(?![\w-])~', (string) $url, $m) ? $m[1] : null;
    }

    public function user() { return $this->belongsTo(User::class); }
}
