<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\AuditEntry;
use App\Models\ClassWeek;
use App\Models\Lesson;
use App\Models\StudyClass;
use App\Models\User;
use App\Models\WeeklySession;
use App\Services\Calendar;
use App\Services\Meetings;
use App\Support\Phone;
use App\Support\Picture;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Programmes on the public page: what each one is, its picture, who coordinates it, and signing up. */
class ProgrammeController extends Controller
{
    public const ABOUT = 'nullable|string|max:12000';

    public const RULES = ['coordinator' => 'nullable|string|max:120', 'coordinator_phone' => 'nullable|string|max:30', 'image' => 'nullable|string|max:900000', 'no_image' => 'boolean', 'image_en' => 'nullable|string|max:900000', 'no_image_en' => 'boolean'];

    /** What the form sends about pictures, and is not a column. */
    public const FILES = ['image', 'no_image', 'image_en', 'no_image_en'];

    public function index(Request $request, Calendar $calendar)
    {
        $user = $request->user()?->isActive() ? $request->user() : null;
        $going = self::going($user);
        $next = Activity::with('weeklySession:id,meeting_url')->whereNotNull('weekly_session_id')->where('cancelled', false)->where('starts_on', '>=', now()->toDateString())->orderBy('starts_on')->get()->unique('weekly_session_id')->keyBy('weekly_session_id');

        return [
            'week' => $calendar->week($user),
            'weekly' => WeeklySession::running()->get()->map(fn (WeeklySession $w) => self::words($w, 'weekly') + $w->only(['weekday', 'start_time', 'place_sw', 'place_en']) + self::online($w, $next[$w->id] ?? null, $user, $going) + ['sign' => $next[$w->id]->id ?? null, 'next_on' => $next[$w->id]->starts_on ?? null, 'going' => in_array($next[$w->id]->id ?? 0, $going)]),
            'special' => Activity::upcoming()->with('studyClass')->where('is_public', true)->whereNull('weekly_session_id')->orderBy('starts_on')->limit(200)->get()->unique(fn (Activity $a) => $a->series ?? "one-$a->id")->take(12)->values()
                ->map(fn (Activity $a) => self::card($a, $user)),
        ];
    }

    private static function going(?User $user): array
    {
        return $user ? DB::table('activity_user')->where('user_id', $user->id)->where('going', true)->pluck('activity_id')->all() : [];
    }

    /** One dated event as visitors see it. A weekly one borrows the picture, the description and the link of its session. */
    public static function card(Activity $a, ?User $user): array
    {
        $going = self::going($user);
        $s = $a->weeklySession;
        $own = self::words($a, 'activity');
        // What it does not say itself is taken from the day whose topic it shares, or from its weekly session.
        if ($of = ($a->topic ? self::repeated($a->topic) : null) ?? ($s ? self::words($s, 'weekly') : null)) {
            foreach (['about_sw', 'about_en', 'coordinator', 'coordinator_phone'] as $k) {
                $own[$k] ??= $of[$k] ?? null;
            }
            if (! $own['picture']) {
                $own = ['picture' => $of['picture'], 'picture_en' => $of['picture_en']] + $own;
            }
        }
        $online = self::online($a, $a, $user, $going);

        return ['kind' => $s ? 'weekly' : 'special', 'key' => "event-$a->id", 'session' => $s?->id] + $own + $a->only(['details_sw', 'details_en', 'starts_on', 'ends_on', 'month_only', 'start_time']) + ['online' => $online['online'] || ($s && $s->meeting_url !== null)] + $online
            + ['class' => $a->studyClass?->is_open ? $a->studyClass->only(['id', 'name', 'name_en', 'starts_on', 'enrolling']) : null, 'sign' => $a->id, 'going' => in_array($a->id, $going)];
    }

    /** The words and pictures of the day whose topic is repeated (activities.topic): an event or a lesson of a class. */
    public static function repeated(string $topic): ?array
    {
        [$kind, $id] = explode('-', $topic);
        if ($kind === 'event') {
            if (! $x = Activity::with('weeklySession')->find($id)) {
                return null;
            }
            $own = self::words($x, 'activity');
            $s = $x->weeklySession;

            return ['about_sw' => $own['about_sw'] ?? $s?->about_sw, 'about_en' => $own['about_en'] ?? $s?->about_en] + ($own['picture'] || ! $s ? [] : self::pictures($s, 'weekly')) + $own;
        }
        if (! $w = ClassWeek::with('studyClass')->find($id)) {
            return null;
        }
        $words = $w->words(Lesson::get()->keyBy('week'));

        $pictures = $w->pictures();

        return ['coordinator' => ($w->teacher ?? $w->studyClass->teacher)?->name, 'coordinator_phone' => null, 'picture_sw' => $pictures['picture'], 'about_sw' => $words['about'] ?? $w->studyClass->about, 'about_en' => $words['about_en'] ?? $w->studyClass->about_en] + $pictures;
    }

    /** The meeting of the next day. Members get the link when its time comes; visitors only learn that it is on; the administrator also sees the link itself. */
    private static function online(Activity|WeeklySession $x, ?Activity $day, ?User $user, array $going): array
    {
        $meeting = $day ? Meetings::ofActivity($day, $user?->managesActivitiesOf($day->department_id) ?? false, in_array($day->id, $going)) : null;

        return ['online' => $x->meeting_url !== null, 'meeting' => $user || ! $meeting ? $meeting : ['url' => null, 'mark' => null] + $meeting] + ($user?->isAdmin() ? ['meeting_url' => $x->meeting_url] : []);
    }

    /** The words, picture, meeting link and coordinator, from the public page or "Website and policies". Day and time are not touched here. */
    public function update(Request $request, string $kind, int $id)
    {
        $x = $kind === 'weekly' ? WeeklySession::where('is_open', true)->findOrFail($id) : Activity::where('cancelled', false)->whereNull('weekly_session_id')->findOrFail($id);
        $data = self::phone($request->validate(['about_sw' => self::ABOUT, 'about_en' => self::ABOUT] + ($kind === 'weekly' ? [] : ['details_sw' => 'nullable|string|max:2000', 'details_en' => 'nullable|string|max:2000', 'study_class_id' => ['nullable', 'integer', Rule::exists('study_classes', 'id')->where('is_open', true)]]) + self::RULES + ['meeting_url' => Meetings::RULE]));
        if (filled($data['meeting_url'] ?? null) && ($kind === 'activity') && ($x->month_only || ! $x->start_time)) {
            $this->refuse('meeting_url', __('Set the day and the time of this programme in the calendar first, then add the link.'));
        }
        $pictures = self::both($data);
        // One language left empty: the other is shown in both.
        foreach (['about', 'details'] as $f) {
            if (array_key_exists($f.'_sw', $data) && array_key_exists($f.'_en', $data)) {
                [$data[$f.'_sw'], $data[$f.'_en']] = [$data[$f.'_sw'] ?? $data[$f.'_en'], $data[$f.'_en'] ?? $data[$f.'_sw']];
            }
        }
        $x->update(array_diff_key($data, array_flip(self::FILES)));
        self::keepBoth($x, $kind, $pictures, $data);
        AuditEntry::record('Changed the words of a programme', $x->title_sw);

        return $this->done(__('Saved'));
    }

    private static function words(Activity|WeeklySession $x, string $kind): array
    {
        return $x->only(['id', 'title_sw', 'title_en', 'about_sw', 'about_en', 'coordinator', 'coordinator_phone']) + self::pictures($x, $kind);
    }

    /** 'picture' is shown to Swahili readers and 'picture_en' to English ones; with only one of them, everyone sees that one. 'picture_sw' is for the form. */
    public static function pictures(Activity|WeeklySession $x, string $kind): array
    {
        $sw = self::picture($x, $kind);
        $en = $x->picture_en_version ? "/picha/programu/$kind/{$x->id}/en?v={$x->picture_en_version}" : null;

        return ['picture' => $sw ?? $en, 'picture_en' => $en, 'picture_sw' => $sw];
    }

    private static function picture(Activity|WeeklySession $x, string $kind): ?string { return $x->picture_version ? "/picha/programu/$kind/{$x->id}?v={$x->picture_version}" : null; }

    /** Takes the picture out of the form's data and keeps it; also puts the phone number in its usual form. */
    public static function phone(array $data): array
    {
        if (filled($data['coordinator_phone'] ?? null)) {
            $data['coordinator_phone'] = Phone::normalize($data['coordinator_phone']);
            Phone::valid($data['coordinator_phone']) || (new self)->refuse('coordinator_phone', __('Check the phone number.'));
        }

        return $data;
    }

    /** The checked picture, before anything is saved. */
    public static function checked(array $data, string $field = 'image'): ?string
    {
        return filled($data[$field] ?? null) ? (Picture::jpeg($data[$field]) ?? (new self)->refuse($field, __('This picture cannot be used. Choose another one.'))) : null;
    }

    /** @return array{0: ?string, 1: ?string} Swahili, English */
    public static function both(array $data): array { return [self::checked($data), self::checked($data, 'image_en')]; }

    public static function keepBoth(Activity|WeeklySession $x, string $kind, array $pictures, array $data): void
    {
        self::keep($x, $kind, $pictures[0], $data['no_image'] ?? false);
        self::keep($x, $kind, $pictures[1], $data['no_image_en'] ?? false, true);
    }

    public static function keep(Activity|WeeklySession|StudyClass $x, string $kind, ?string $picture, bool $remove, bool $english = false): void
    {
        $of = "$kind-{$x->id}".($english ? '-en' : '');
        $column = $english ? 'picture_en_version' : 'picture_version';
        if ($picture) {
            DB::table('programme_pictures')->updateOrInsert(['of' => $of], ['data' => $picture]);
            $x->update([$column => now()->getTimestampMs()]);
        } elseif ($remove) {
            DB::table('programme_pictures')->where('of', $of)->delete();
            $x->update([$column => null]);
        }
    }

    public function show(string $kind, int $id, ?string $lang = null)
    {
        $x = match ($kind) {
            'weekly' => WeeklySession::where('is_open', true)->findOrFail($id),
            'class' => StudyClass::findOrFail($id),
            default => Activity::where('cancelled', false)->findOrFail($id),
        };
        abort_unless($kind !== 'activity' || $x->is_public || auth()->user()?->isActive(), 404);
        $data = DB::table('programme_pictures')->where('of', "$kind-$id".($lang ? "-$lang" : ''))->value('data');
        abort_unless($data, 404);

        return response(base64_decode($data), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=604800']);
    }
}
