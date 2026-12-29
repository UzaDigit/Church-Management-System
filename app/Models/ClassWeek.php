<?php

namespace App\Models;

use App\Support\Operating;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** One week or lesson of a class: topic, teacher, day, notes and materials. Students see inside once it is activated. */
class ClassWeek extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['meeting_url'];

    protected function casts(): array { return ['week' => 'integer', 'activated_at' => 'datetime', 'ended_at' => 'datetime', 'notes_private' => 'boolean']; }

    public function studyClass() { return $this->belongsTo(StudyClass::class); }

    public function teacher() { return $this->belongsTo(User::class, 'teacher_id'); }

    public function resources() { return $this->belongsToMany(Resource::class); }

    public function claims() { return $this->belongsToMany(User::class, 'class_claims'); }

    /** The topic and scripture as shown. Without its own, a week of the journey takes the usual ones; any other lesson is only numbered. $lessons: Lesson by week. */
    public function words(Collection $lessons): array
    {
        $usual = $this->studyClass->isJourney() ? $lessons[$this->week] ?? null : null;
        [$en, $sw] = $this->studyClass->part($this->week);

        return ['title_sw' => $this->title ?? $usual?->title_sw ?? $sw, 'title_en' => $this->title_en ?? $this->title ?? $usual?->title_en ?? $en, 'verse' => $this->verse ?? $usual?->verse, 'verse_en' => ! $this->verse && $usual ? $usual->verse_en : null];
    }

    /** Address of the lesson's picture, open to everyone. */
    public function picture(): ?string { return $this->picture_version ? "/picha/somo/{$this->id}?v={$this->picture_version}" : null; }

    /**
     * The picture to show. A week of the journey that keeps its usual topic has one ready in both languages (public/weeks), because the topic is
     * written on it; a picture put by the teacher takes its place, in either language.
     */
    public function pictures(): array
    {
        $ready = ! $this->picture_version && ! in_array($this->week, Lesson::renamed(), true) && $this->title === null && $this->title_en === null && $this->studyClass->isJourney();

        return ['picture' => $ready ? "/weeks/sw-{$this->week}.jpg" : $this->picture(), 'picture_en' => $ready ? "/weeks/en-{$this->week}.jpg" : null, 'own_picture' => (bool) $this->picture_version];
    }

    /** The moment the lesson begins. Without a time, the whole day counts. */
    public function startsAt(): Carbon { return Carbon::parse(trim($this->held_on.' '.($this->start_time ?? $this->studyClass->start_time))); }

    public function endsAt(): Carbon { return $this->start_time ?? $this->studyClass->start_time ? $this->startsAt()->addHours(Operating::get('meeting_hours')) : $this->startsAt()->endOfDay(); }

    /** By the date and time alone: soon, live or held. */
    public function phase(): string { return now()->lessThan($this->startsAt()) ? 'soon' : (now()->lessThan($this->endsAt()) ? 'live' : 'held'); }

    public function isActive(): bool { return $this->activated_at !== null; }

    /** Notes that anyone may read: the lesson is open, and the teacher did not keep them for the students. */
    public function readable(): bool { return $this->isActive() && ! $this->notes_private && $this->hasNotes() && $this->studyClass->is_open; }

    public function hasNotes(): bool { return filled($this->notes) || filled($this->notes_en); }

    /** Was open, and closed again on its day or later. */
    public function hasEnded(): bool { return ! $this->isActive() && $this->ended_at !== null; }

    /** From its day on, or earlier when the coordinator has opened it. */
    public function mayBeMarked(): bool { return $this->isActive() || $this->held_on <= now()->toDateString(); }

    /** Who may see the inside of the week before it opens, and its students. It gives no right to change anything. */
    public function taughtBy(User $user): bool
    {
        return $user->managesClasses() || ($user->isActive() && in_array($user->id, [$this->teacher_id, $this->studyClass->teacher_id], true));
    }
}
