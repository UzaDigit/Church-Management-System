<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One of the ten weeks of a class: topic, teacher, day, notes and materials. Students see inside once it is activated. */
class ClassWeek extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['meeting_url'];

    protected function casts(): array { return ['week' => 'integer', 'activated_at' => 'datetime', 'ended_at' => 'datetime']; }

    public function studyClass() { return $this->belongsTo(StudyClass::class); }

    public function teacher() { return $this->belongsTo(User::class, 'teacher_id'); }

    public function resources() { return $this->belongsToMany(Resource::class); }

    public function claims() { return $this->belongsToMany(User::class, 'class_claims'); }

    /** Address of the lesson's picture, open to everyone. */
    public function picture(): ?string { return $this->picture_version ? "/picha/somo/{$this->id}?v={$this->picture_version}" : null; }

    public function isActive(): bool { return $this->activated_at !== null; }

    /** Was open, and closed again on its day or later. */
    public function hasEnded(): bool { return ! $this->isActive() && $this->ended_at !== null; }

    /** From its day on, or earlier when the coordinator has opened it. */
    public function mayBeMarked(): bool { return $this->isActive() || $this->held_on <= now()->toDateString(); }

    public function taughtBy(User $user): bool
    {
        return $user->managesClasses() || ($user->isActive() && in_array($user->id, [$this->teacher_id, $this->studyClass->teacher_id], true));
    }
}
