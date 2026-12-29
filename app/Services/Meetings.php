<?php

namespace App\Services;

use App\Support\Operating;
use App\Models\Activity;
use App\Models\ClassWeek;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Online meetings. The link leaves the server only when the time has come, or to whoever leads the meeting,
 * so nobody can find it early. It stays open for a few hours (config kdtc.meeting_hours).
 */
class Meetings
{
    public const RULE = 'nullable|url:https|max:500';

    /** What one person gets about a meeting. Null when it has no time, or is over. */
    public static function present(?string $url, string $day, ?string $time, bool $leads, ?array $mark = null, ?int $minutes = null): ?array
    {
        if (! $time) {
            return null;
        }
        $at = Carbon::parse($day.' '.substr($time, 0, 5));
        // Never closed before the lesson itself is over.
        $until = $at->copy()->addMinutes(max(Operating::get('meeting_hours') * 60, $minutes ?? 0));
        if ($until->isPast()) {
            return null;
        }
        $live = $at->lessThanOrEqualTo(now());

        // 'mark' is where the app says "I am here" when the person presses the button.
        return ['online' => (bool) $url, 'at' => $at->timestamp, 'until' => $until->timestamp, 'live' => $live, 'leads' => $leads, 'url' => $live || $leads ? $url : null, 'mark' => $live ? $mark : null];
    }

    public static function ofActivity(Activity $a, bool $leads, bool $going): ?array
    {
        if ($a->month_only || $a->cancelled) {
            return null;
        }
        if (! ($url = $a->meeting_url ?? $a->weeklySession?->meeting_url)) {
            return null;
        }
        // An event of several days has a meeting on each of them.
        $day = $a->ends_on ? min($a->ends_on, max($a->starts_on, now()->toDateString())) : $a->starts_on;

        return self::present($url, $day, $a->start_time, $leads, $going ? null : ["activities/{$a->id}/going", ['going' => true]]);
    }

    /** For students of the class and its teachers, also when it is held in a room. A week that was ended has none. */
    public static function ofWeek(ClassWeek $w, User $user, bool $enrolled, bool $claimed): ?array
    {
        $leads = $w->taughtBy($user);
        $c = $w->studyClass;
        if ($w->hasEnded() || ! $c->is_open || ! ($enrolled || $leads)) {
            return null;
        }

        return self::present($w->meeting_url ?? $c->meeting_url, $w->held_on, $w->start_time ?? $c->start_time, $leads, $enrolled && $w->isActive() && ! $claimed ? ["classes/{$c->id}/weeks/{$w->week}/done", ['done' => true]] : null, $c->length());
    }

    /** Meetings of today that this person may join, for the bar at the top of every page. */
    public function today(User $user): array
    {
        $days = [now()->subDay()->toDateString(), now()->toDateString()];   // one that began last night may still be on
        $rows = [];
        $events = Activity::with(['weeklySession:id,meeting_url', 'people' => fn ($q) => $q->whereKey($user->id)])->where('cancelled', false)->where('month_only', false)->whereNotNull('start_time')
            ->where(fn ($q) => $q->whereNotNull('meeting_url')->orWhereHas('weeklySession', fn ($q) => $q->whereNotNull('meeting_url')))
            ->where(fn ($q) => $q->whereIn('starts_on', $days)->orWhere(fn ($q) => $q->where('starts_on', '<', $days[1])->where('ends_on', '>=', $days[0])))->get();
        foreach ($events as $a) {
            $rows[] = ['key' => "a{$a->id}", 'title_sw' => $a->title_sw, 'title_en' => $a->title_en, 'meeting' => self::ofActivity($a, $user->managesActivitiesOf($a->department_id), (bool) $a->people->first()?->pivot->going)];
        }
        $weeks = ClassWeek::with(['studyClass' => fn ($q) => $q->withExists(['students as enrolled' => fn ($q) => $q->whereKey($user->id)]), 'claims' => fn ($q) => $q->whereKey($user->id)])->whereIn('held_on', $days)
            ->whereHas('studyClass', fn ($q) => $q->where('is_open', true)->where(fn ($q) => $q->whereNotNull('start_time')->orWhereNotNull('class_weeks.start_time')))->get();
        $lessons = $weeks->isEmpty() ? collect() : Lesson::get()->keyBy('week');
        foreach ($weeks as $w) {
            $rows[] = ['key' => "w{$w->id}", 'title_sw' => $w->studyClass->name.': '.$w->words($lessons)['title_sw'], 'title_en' => $w->studyClass->english().': '.$w->words($lessons)['title_en'],
                'meeting' => self::ofWeek($w, $user, (bool) $w->studyClass->enrolled, $w->claims->isNotEmpty())];
        }

        return collect($rows)->filter(fn ($r) => $r['meeting'])->sortBy('meeting.at')->values()->all();
    }
}
