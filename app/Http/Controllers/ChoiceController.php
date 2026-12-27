<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Lesson;
use App\Models\User;
use App\Support\Choices;
use App\Support\Operating;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** System setup: the lists people choose from, the numbers KDTC works by, and the plan of the ten weeks. Administrators only (see routes/web.php). */
class ChoiceController extends Controller
{
    public function index()
    {
        $present = Choices::present();

        return [
            'lists' => collect(config('choices'))->map(function ($c, $list) use ($present) {
                $used = Choices::used($list)->flip();
                $came = in_array($list, Choices::TAGS, true) ? config("calling.tags.$list") : $c['items'];

                return ['key' => $list, 'in' => $c['in'], 'sw' => $c['sw'], 'en' => $c['en'],
                    'items' => array_map(fn ($i) => $i + ['fixed' => in_array($i['key'], $c['fixed'], true), 'stays' => isset($came[$i['key']]) || isset($used[$i['key']])], $present[$list])];
            })->values(),
            'rules' => collect(config('operating'))->map(fn ($r, $key) => ['key' => $key, 'in' => $r[0], 'start' => $r[1], 'min' => $r[2], 'max' => $r[3], 'step' => $r[4], 'sw' => $r[5], 'en' => $r[6], 'value' => Operating::get($key)])->values(),
            'lessons' => Lesson::inOrder()->get(['week', 'title_sw', 'title_en', 'verse', 'verse_en']),
        ];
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
            // Fewer weeks are needed now, so some have enough already. Nobody loses a certificate when more are needed.
            if (($changed['graduate_weeks'] ?? 99) < $before['graduate_weeks']) {
                User::active()->whereNull('completed_on')->where('weeks_completed', '>=', $changed['graduate_weeks'])->get()->each(fn (User $u) => $u->setWeeks($u->weeks_completed));
            }
        });

        return $this->done(__('Saved'));
    }

    /** The usual topics of the ten weeks. A week that a class renamed for itself keeps its own words. */
    public function lessons(Request $request)
    {
        $data = $request->validate(['lessons' => 'required|array|size:10', 'lessons.*' => 'array:week,title_sw,title_en,verse,verse_en', 'lessons.*.week' => 'required|integer|between:1,10|distinct',
            'lessons.*.title_sw' => 'required|string|max:120', 'lessons.*.title_en' => 'required|string|max:120', 'lessons.*.verse' => 'nullable|string|max:120', 'lessons.*.verse_en' => 'nullable|string|max:120']);
        foreach ($data['lessons'] as $l) {
            $row = Lesson::where('week', $l['week'])->firstOrFail();
            $row->fill($l);
            $row->own_topic = $row->own_topic || $row->isDirty(['title_sw', 'title_en']);
            $row->save();
        }
        AuditEntry::record('Changed the plan of the ten weeks');

        return $this->done(__('Saved'));
    }
}
