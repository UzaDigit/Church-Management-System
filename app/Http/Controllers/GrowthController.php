<?php

namespace App\Http\Controllers;

use App\Models\GrowthCheck;
use App\Models\Notice;
use App\Models\StudyClass;
use App\Services\Growth;
use App\Services\GrowthAnalysis;
use Illuminate\Http\Request;

class GrowthController extends Controller
{
    public function index(Request $request, Growth $growth)
    {
        $me = $request->user();
        $row = fn (GrowthCheck $c) => $c->only(['id', 'taken_on', 'next_step', 'shared', 'for_leaders']) + ['areas' => $c->areas()];
        $students = StudyClass::where('teacher_id', $me->id)->with('students:id,name')->get()->flatMap->students->unique('id');

        return [
            'areas' => $this->areas(), 'advice' => collect(config('growth_advice'))->map(fn ($a) => collect($a)->except(['leader', 'group'])),
            'mine' => GrowthCheck::where('user_id', $me->id)->orderBy('taken_on')->orderBy('id')->get()->map($row),
            'due' => $growth->isDue($me),
            'steps' => $growth->steps(collect([$me]))[$me->id],
            'has_teacher' => StudyClass::whereNotNull('teacher_id')->whereHas('students', fn ($q) => $q->whereKey($me->id))->exists(),
            // Only what a student chose to share with their class teacher.
            'shared' => GrowthCheck::whereIn('user_id', $students->pluck('id'))->where('shared', true)->latest('taken_on')->latest('id')->limit(200)->get()
                ->map(fn ($c) => $row($c) + ['name' => $students->firstWhere('id', $c->user_id)->name]),
            'overview' => $me->managesClasses() ? $growth->overview() : null,
        ];
    }

    /** Only for administrators, and only the people who allowed it. */
    public function analysis(Request $request, GrowthAnalysis $analysis)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $result = $analysis->build();

        return ['areas' => $this->areas(), 'area_results' => $result['areas'], 'advice' => collect(config('growth_advice'))->map(fn ($a) => collect($a)->only(['verse', 'leader', 'group']))] + $result;
    }

    public function remind(Request $request, GrowthAnalysis $analysis)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $sw = 'Muda wa kujitathmini umefika. Itakuchukua kama dakika tatu.';
        // Nobody is reminded twice in a week.
        $done = Notice::where('text_sw', $sw)->where('created_at', '>', now()->subDays(7))->pluck('user_id');
        $ids = $analysis->due()->diff($done)->reject(fn ($id) => $id === $request->user()->id);
        $ids->each(fn ($id) => Notice::send($id, 'It is time for your self-check. It takes about three minutes.', $sw, 'growth'));

        return $this->done($ids->isEmpty() ? __('Everyone was reminded this week.') : __(':count people were reminded.', ['count' => $ids->count()]));
    }

    /** The member changes their mind about who sees it. */
    public function share(Request $request, GrowthCheck $check)
    {
        abort_unless($check->user_id === $request->user()->id, 404);
        $check->update($request->validate(['for_leaders' => 'required|boolean']));

        return $this->done(__('Saved'));
    }

    private function areas()
    {
        return collect(config('growth.areas'))->map(fn ($a, $key) => ['key' => $key, 'name_sw' => $a['sw'], 'name_en' => $a['en'], 'items' => collect($a['items'])->map(fn ($i, $n) => ['key' => $key.'_'.($n + 1), 'text_sw' => $i['sw'], 'text_en' => $i['en']])])->values();
    }

    public function store(Request $request)
    {
        $rules = ['answers' => 'required|array', 'next_step' => 'nullable|string|max:500', 'shared' => 'required|boolean', 'for_leaders' => 'required|boolean'];
        $keys = [];
        foreach (config('growth.areas') as $key => $area) {
            foreach (array_keys($area['items']) as $n) {
                $keys[] = $name = $key.'_'.($n + 1);
                $rules['answers.'.$name] = 'required|integer|min:1|max:5';
            }
        }
        $data = $request->validate($rules, ['answers.*.required' => __('Please answer every statement.')]);
        $data['answers'] = array_map('intval', array_intersect_key($data['answers'], array_flip($keys)));

        // Within a month it corrects the last one, so the checks stay far enough apart to show change.
        $last = GrowthCheck::where('user_id', $request->user()->id)->where('taken_on', '>', now()->subDays(30)->toDateString())->latest('id')->first();
        $last ? $last->update($data) : GrowthCheck::create($data + ['user_id' => $request->user()->id, 'taken_on' => now()->toDateString()]);

        return $this->done(__('Saved'));
    }

    public function destroy(Request $request, GrowthCheck $check)
    {
        abort_unless($check->user_id === $request->user()->id, 404);
        $check->delete();

        return $this->done(__('Removed'));
    }
}
