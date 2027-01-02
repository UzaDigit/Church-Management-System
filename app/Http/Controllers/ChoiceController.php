<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Lesson;
use App\Models\StudyClass;
use App\Models\User;
use App\Services\ClassClock;
use App\Support\Choices;
use App\Support\Operating;
use App\Support\Series;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** System setup: the lists people choose from, the numbers KDTC works by, and the lessons of the ready classes. Administrators only (see routes/web.php). */
class ChoiceController extends Controller
{
    public function index()
    {
        return [
            'lists' => collect(config('choices'))->keys()->map(fn ($list) => self::list($list)),
            'rules' => collect(config('operating'))->map(fn ($r, $key) => ['key' => $key, 'in' => $r[0], 'start' => $r[1], 'min' => $r[2], 'max' => $r[3], 'step' => $r[4], 'sw' => $r[5], 'en' => $r[6], 'value' => Operating::get($key)])->values(),
            'plans' => $this->plans(),
        ];
    }

    /** One list as the screens change it (ChoiceList.vue). */
    public static function list(string $list): array
    {
        $c = config("choices.$list");
        $used = Choices::used($list)->flip();
        $came = ($c['free'] ?? false) ? [] : (in_array($list, Choices::TAGS, true) ? config("calling.tags.$list") : $c['items']);

        return ['key' => $list, 'in' => $c['in'], 'sw' => $c['sw'], 'en' => $c['en'],
            'items' => array_map(fn ($i) => $i + ['fixed' => in_array($i['key'], $c['fixed'], true), 'stays' => isset($came[$i['key']]) || isset($used[$i['key']])], Choices::present()[$list])];
    }

    public function save(Request $request, string $list)
    {
        abort_unless(config("choices.$list") !== null, 404);
        $data = $request->validate(['items' => 'required|array|min:1|max:60', 'items.*' => 'array:key,sw,en,off', 'items.*.key' => 'nullable|string|max:30', 'items.*.sw' => 'required|string|max:90', 'items.*.en' => 'nullable|string|max:90', 'items.*.off' => 'required|boolean']);
        Choices::save($list, $data['items']);
        AuditEntry::record('Changed a list', config('choices.'.$list.'.sw'));

        return $this->done(__('Saved'));
    }

    public function rules(Request $request)
    {
        $rules = [];
        foreach (config('operating') as $key => $r) {
            $rules["rules.$key"] = "sometimes|required|numeric|min:{$r[2]}|max:{$r[3]}".($r[4] === 1 ? '|integer' : '');
        }
        $new = $request->validate(['rules' => 'required|array:'.implode(',', array_keys(config('operating')))] + $rules)['rules'];
        $new = collect($new)->map(fn ($v, $k) => config("operating.$k.4") === 1 ? (int) $v : round((float) $v, 1))->all();
        $before = Operating::all();
        $all = array_replace($before, $new);
        foreach ([['growth_area', 'growth_low'], ['growth_low', 'growth_strong'], ['testimony_min', 'testimony_max'], ['bible_late', 'bible_stopped']] as [$less, $more]) {
            if ($all[$less] >= $all[$more]) {
                $this->refuse("rules.$less", __('This must be less than ":other".', ['other' => config("operating.$more.".(app()->isLocale('sw') ? 5 : 6))]));
            }
        }
        $changed = array_filter($new, fn ($v, $k) => $v != $before[$k], ARRAY_FILTER_USE_BOTH);
        DB::transaction(function () use ($new, $changed, $before) {
            Operating::save($new);
            foreach ($changed as $key => $v) {
                AuditEntry::record('Changed a working rule', config("operating.$key.5").": $v", [$key => [$before[$key], $v]]);
            }
            if (($changed['test_pass'] ?? 101) < $before['test_pass']) {
                app(\App\Services\ClassTest::class)->again();
            }
            if (($changed['group_from'] ?? 501) < $before['group_from']) {
                app(\App\Services\HomeGroups::class)->run();
            }
            // Fewer weeks are needed now, so some have enough already. Nobody loses a certificate when more are needed.
            if (($changed['graduate_weeks'] ?? 99) < $before['graduate_weeks']) {
                User::active()->whereNull('completed_on')->where('weeks_completed', '>=', $changed['graduate_weeks'])->get()->each(fn (User $u) => $u->setWeeks($u->weeks_completed));
                StudyClass::where('kind', '!=', 'journey')->whereHas('students')->get()->each(fn (StudyClass $c) => app(ClassClock::class)->graduate($c));
            }
        });

        return $this->done(__('Saved'));
    }

    /** The usual lessons of every class KDTC has ready. Classes KDTC made itself have their words inside the class, so they are only named. */
    private function plans(): array
    {
        $ready = collect(config('series.classes'))->map(fn ($c, $key) => ['key' => $key, 'name_sw' => $c['name'], 'name_en' => $c['name_en'], 'picture' => "/weeks/$key/sw-0.jpg", 'picture_en' => "/weeks/$key/en-0.jpg",
            'lessons' => collect($c['lessons'])->keys()->map(fn ($i) => ['week' => $i + 1] + Series::lesson($key, $i + 1))]);

        // In the order the classes come in the year; one that no class uses yet stands last.
        $on = StudyClass::where('is_open', true)->byDate()->get(['id', 'kind', 'ready', 'starts_on'])->mapToGroups(fn (StudyClass $c) => [$c->isJourney() ? 'journey' : ($c->ready ?? "own-$c->id") => $c->starts_on])->map->first();

        return collect([
            ['key' => 'journey', 'name_sw' => 'Safari ya Kugundua Kusudi', 'name_en' => 'Purpose Discovery Journey', 'picture' => '/weeks/sw-1.jpg', 'picture_en' => '/weeks/en-1.jpg',
                'lessons' => Lesson::inOrder()->get()->map(fn (Lesson $l) => $l->only(['week', 'title_sw', 'title_en', 'verse', 'verse_en']) + Series::journeyAbout($l->week, $l->own_topic))],
            ...$ready->values(),
            ...StudyClass::whereNull('ready')->where('kind', '!=', 'journey')->where('is_open', true)->orderBy('id')->get()->map(fn (StudyClass $c) => ['key' => null, 'id' => $c->id, 'name_sw' => $c->name, 'name_en' => $c->english(), 'count' => $c->lessons] + $c->cover()),
        ])->sortBy(fn ($p) => $on[$p['key'] ?? "own-{$p['id']}"] ?? '9999')->values()->all();
    }

    /** The usual topics, scriptures and descriptions of one class. A lesson that a class renamed for itself keeps its own words. */
    public function lessons(Request $request, string $key = 'journey')
    {
        $of = $key === 'journey' ? 10 : count(config("series.classes.$key.lessons") ?? abort(404));
        $data = $request->validate(['lessons' => "required|array|size:$of", 'lessons.*' => 'array:week,title_sw,title_en,verse,verse_en,about,about_en,renamed', 'lessons.*.week' => "required|integer|between:1,$of|distinct",
            'lessons.*.title_sw' => 'required|string|max:120', 'lessons.*.title_en' => 'required|string|max:120', 'lessons.*.verse' => 'nullable|string|max:120', 'lessons.*.verse_en' => 'nullable|string|max:120', 'lessons.*.about' => 'nullable|string|max:600', 'lessons.*.about_en' => 'nullable|string|max:600']);
        DB::transaction(function () use ($data, $key) {
            foreach ($key === 'journey' ? $data['lessons'] : [] as $l) {
                $row = Lesson::where('week', $l['week'])->firstOrFail();
                $row->fill(array_intersect_key($l, array_flip(['title_sw', 'title_en', 'verse', 'verse_en'])));
                $row->own_topic = $row->own_topic || $row->isDirty(['title_sw', 'title_en']);
                $row->save();
            }
            Series::save($key, collect($data['lessons'])->keyBy('week')->all());
        });
        AuditEntry::record('Changed the plan of a class', $key === 'journey' ? 'Safari ya Kugundua Kusudi' : config("series.classes.$key.name"));

        return $this->done(__('Saved'));
    }
}
