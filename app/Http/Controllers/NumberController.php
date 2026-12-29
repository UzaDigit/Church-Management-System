<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\AuditEntry;
use App\Models\CallingAssessment;
use App\Models\Centre;
use App\Models\Certificate;
use App\Models\FollowUp;
use App\Models\GrowthCheck;
use App\Models\Resource;
use App\Models\Setting;
use App\Models\Testimony;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** KDTC in numbers, on the public page. Always counted from the records; nobody's name is involved. */
class NumberController extends Controller
{
    private const COOKIE = 'kdtc_visitor';

    /** Called when the public page opens. A device is counted once, with a cookie that says nothing about the person. */
    public function visit(Request $request)
    {
        $new = ! $request->cookie(self::COOKIE) && ! preg_match('/bot|crawl|spider|preview|headless/i', (string) $request->userAgent());
        if ($new) {
            DB::table('counters')->insertOrIgnore(['name' => 'visits', 'value' => 0]);
            DB::table('counters')->where('name', 'visits')->increment('value');
        }
        $setting = $this->setting();
        $rows = collect($this->count())->map(fn ($n, $key) => ['key' => $key, 'value' => $n + ($setting['before'][$key] ?? 0), 'sw' => config("numbers.$key.sw"), 'en' => config("numbers.$key.en")])
            ->filter(fn ($r) => ! in_array($r['key'], $setting['hidden'], true) && $r['value'] >= max(1, $setting['min']))->values();
        $answer = response()->json(['rows' => $rows]);

        return $new ? $answer->withCookie(cookie(self::COOKIE, '1', 60 * 24 * 365)) : $answer;
    }

    public function index()
    {
        $count = $this->count();

        return ['rows' => collect(config('numbers'))->map(fn ($c, $key) => $c + ['key' => $key, 'count' => $count[$key]])->values(), 'setting' => $this->setting()];
    }

    public function save(Request $request)
    {
        $keys = array_keys(config('numbers'));
        $early = array_keys(array_filter(config('numbers'), fn ($c) => $c['before']));
        $data = $request->validate(['min' => 'required|integer|min:1|max:100000', 'hidden' => 'present|array', 'hidden.*' => 'in:'.implode(',', $keys), 'before' => 'present|array:'.implode(',', $early), 'before.*' => 'nullable|integer|min:0|max:10000000']);
        $data['before'] = array_filter(array_map('intval', $data['before']));
        Setting::updateOrCreate(['key' => 'numbers'], ['value' => $data]);
        AuditEntry::record('Set the public numbers', collect($data['before'])->map(fn ($n, $key) => "$key +$n")->implode(', ') ?: null);

        return $this->done(__('Saved'));
    }

    private function setting(): array { return Setting::read('numbers', ['min' => 1, 'hidden' => [], 'before' => []]); }

    /** @return array<string, int> */
    private function count(): array
    {
        $count = [
            'members' => User::active()->count(),
            // People, not follow-ups: those whose follow-up ended with them receiving Jesus. Those saved before they came are not in it.
            'saved' => FollowUp::where('result', 'saved')->distinct()->count('user_id') + FollowUp::where('result', 'saved')->whereNull('user_id')->distinct()->count('guest_phone'),
            'visits' => (int) DB::table('counters')->where('name', 'visits')->value('value'),
            'growth' => GrowthCheck::distinct()->count('user_id'),
            'chapters' => DB::table('bible_reads')->count() + (int) DB::table('bible_plans')->whereNull('finished_on')->sum('times') * config('bible.all') + (int) DB::table('bible_plans')->whereNotNull('finished_on')->sum(DB::raw('times - 1')) * config('bible.all'),
            'calling' => CallingAssessment::whereNotNull('completed_at')->distinct()->count('user_id'),
            'students' => DB::table('study_class_user')->distinct()->count('user_id'),
            // The last number of every year, so certificates given on paper before the system count too (Certificates::startAfter).
            'certificates' => max(0, (int) DB::table('counters')->where('name', 'like', 'certificate-%')->sum('value') - Certificate::whereNotNull('revoked_at')->count()),
            'testimonies' => Testimony::where('status', 'approved')->count(),
            'attended' => DB::table('activity_user')->where('attended', true)->count(),
            'library' => Resource::where('for_class', false)->count(),
            'programmes' => Activity::upcoming()->where('is_public', true)->count(),
            'centres' => Centre::where('is_open', true)->count(),
        ];

        return array_replace(array_fill_keys(array_keys(config('numbers')), 0), $count);
    }
}
