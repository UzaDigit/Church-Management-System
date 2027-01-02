<?php

namespace App\Models;

use App\Http\Controllers\ProgrammeController;
use App\Support\Agenda;
use App\Support\Operating;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class StudyClass extends Model
{
    public const WEEKS = 10;

    /** The first day of a class whose dates are not chosen yet. So far away that nothing opens, counts or is announced; the pages say "to be announced". */
    public const LATER = '2099-01-01';

    protected $guarded = ['id'];

    protected $attributes = ['kind' => 'journey', 'lessons' => self::WEEKS, 'every' => 7];

    protected $hidden = ['meeting_url', 'test'];

    protected function casts(): array
    {
        return ['is_open' => 'boolean', 'enrolling' => 'boolean', 'test' => 'array', 'test_open' => 'boolean', 'pre_open' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::created(function (StudyClass $class) {
            $class->plan();
        });
        // A new start day or rhythm sets the days again. What was already taught keeps its day.
        // Moved to a later time: the students hear again when the test before it opens.
        static::updating(function (StudyClass $class) {
            if ($class->isDirty('starts_on') && $class->preTestDay() > now()->toDateString()) {
                $class->pre_told_on = null;
            }
        });
        static::updated(function (StudyClass $class) {
            if ($class->wasChanged(['starts_on', 'every'])) {
                $class->weeks()->get()->each(fn (ClassWeek $w) => $w->setRelation('studyClass', $class)->isTaught() || $w->update(['held_on' => $class->dayOf($w->week)]));
            }
        });
    }

    /** As they come in the year: the first to begin at the top, those without a date at the end (their day is LATER). The same everywhere. */
    public function scopeByDate($query) { return $query->orderBy('starts_on')->orderBy('id'); }

    /** The day the test before the class opens by itself, or null while the dates are not chosen. */
    public function preTestDay(): ?string { return $this->isUndated() ? null : Carbon::parse($this->starts_on)->subDays((int) Operating::get('pretest_days'))->toDateString(); }

    /** Safari ya Kugundua Kusudi: ten weeks, and its graduates get the KDTC certificate. Any other class has its own number of lessons and its own graduates. */
    public function isJourney(): bool { return $this->kind === 'journey'; }

    /** Makes the lessons that are still missing, each some days after the one before. $topics are the names of the lessons, in order. */
    public function plan(array $topics = []): void
    {
        $last = $this->weeks()->reorder()->orderByDesc('week')->first();
        for ($n = ($last->week ?? 0) + 1; $n <= $this->lessons; $n++) {
            $day = $last ? Carbon::parse($last->held_on)->addDays($this->every) : Carbon::parse($this->starts_on);
            $last = $this->weeks()->create(['week' => $n, 'held_on' => $day->toDateString(), 'title' => $topics[$n - 1] ?? null]);
        }
    }

    /** Its words in config/series.php, when it is one of the ready classes. */
    public function series(): ?array { return $this->ready ? config("series.classes.{$this->ready}") : null; }

    /** The day of one lesson by the plan: the first day, and then every so many days. */
    public function dayOf(int $week): string { return Carbon::parse($this->starts_on)->addDays(($week - 1) * $this->every)->toDateString(); }

    /** Lessons a student must take to graduate: the same rule for every class (config/operating.php), or all of them in a shorter one. */
    public function needed(): int { return min((int) Operating::get('graduate_weeks'), $this->lessons); }

    /** The last lesson has come, or the class was ended. Until then nobody graduates who has not taken all. */
    public function isFinishing(): bool { return ! $this->is_open || $this->weeks()->where('week', $this->lessons)->where(fn ($q) => $q->whereNotNull('activated_at')->orWhereNotNull('ended_at'))->exists(); }

    /** Graduates of a class that is not the journey. */
    public function graduates() { return $this->belongsToMany(User::class, 'class_graduates')->withPivot('graduated_on')->withTimestamps(); }

    /** Which facilitator guide this class follows (config/agenda.php), if any. */
    public function guide(): ?string { return $this->isJourney() ? 'journey' : ($this->ready && Agenda::has($this->ready) ? $this->ready : null); }

    /** Minutes of each lesson: what the administrator chose, or the full lesson of the guide. */
    public function length(): ?int { return $this->minutes ?? Agenda::lengths($this->guide())[0] ?? null; }

    public function isUndated(): bool { return $this->starts_on >= self::LATER; }

    /** Its name for an English reader. */
    public function english(): string { return $this->name_en ?: (string) $this->name; }

    /** "Week 3" in the journey, "Lesson 3" in any other class: [English, Swahili]. */
    public function part(int $n): array { return $this->isJourney() ? ["Week $n", "Wiki ya $n"] : ["Lesson $n", "Somo la $n"]; }

    /** The cover: its own, that of its programme, or that of the first lesson that has one. */
    public function cover(): array
    {
        if ($this->picture_version) {
            return ['picture' => "/picha/programu/class/{$this->id}?v={$this->picture_version}", 'picture_en' => null];
        }
        $programme = $this->isJourney() ? null : Activity::where('study_class_id', $this->id)->where('is_public', true)->where('cancelled', false)->where(fn ($q) => $q->whereNotNull('picture_version')->orWhereNotNull('picture_en_version'))->first();
        if ($programme) {
            return array_diff_key(ProgrammeController::pictures($programme, 'activity'), ['picture_sw' => 1]);
        }
        if ($this->series()) {
            return ['picture' => "/weeks/{$this->ready}/sw-0.jpg", 'picture_en' => "/weeks/{$this->ready}/en-0.jpg"];
        }
        foreach ($this->weeks as $w) {
            $p = $w->setRelation('studyClass', $this)->pictures();
            if ($p['picture']) {
                return ['picture' => $p['picture'], 'picture_en' => $p['picture_en']];
            }
        }

        return ['picture' => null, 'picture_en' => null];
    }

    public function preTests() { return $this->hasMany(PreTest::class); }

    public function testResults() { return $this->hasMany(TestResult::class); }

    public function weeks() { return $this->hasMany(ClassWeek::class)->orderBy('week'); }

    public function students() { return $this->belongsToMany(User::class); }

    public function teacher() { return $this->belongsTo(User::class, 'teacher_id'); }

    public function centre() { return $this->belongsTo(Centre::class); }

    /** Classes still on the way: open, and the last week not reached. */
    public function scopeUnderWay($query)
    {
        return $query->where('is_open', true)->where('kind', 'journey')->whereHas('weeks', fn ($q) => $q->where('week', self::WEEKS)->whereNull('activated_at')->whereNull('ended_at'));
    }
}
