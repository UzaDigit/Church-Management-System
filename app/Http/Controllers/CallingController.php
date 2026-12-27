<?php

namespace App\Http\Controllers;

use App\Models\CallingAssessment;
use App\Models\User;
use App\Services\CallingScore;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Biblical calling discovery. Words and questions: config/calling.php. */
class CallingController extends Controller
{
    private const TAGS = ['heart' => 'heart_tags', 'abilities' => 'ability_tags', 'experiences' => 'experience_tags'];

    public function index(Request $request)
    {
        return $this->words() + [
            'questions' => collect(config('calling.questions'))->map(fn ($q, $id) => ['id' => $id, 'text' => collect($q)->only(['sw', 'en'])])->values(),
            'limits' => config('calling.limits'),
            'mine' => CallingAssessment::where('user_id', $request->user()->id)->latest('completed_at')->latest('id')->get()->map(fn ($a) => $this->row($a)),
        ];
    }

    public function store(Request $request, CallingScore $score)
    {
        $rules = ['answers' => 'required|array'];
        foreach (array_keys(config('calling.questions')) as $id) {
            $rules["answers.$id"] = 'required|integer|min:1|max:5';
        }
        foreach (config('calling.limits') as $group => $limit) {
            $rules[$group] = "present|array|max:$limit";
            $rules["$group.*"] = ['string', 'distinct', Rule::in(array_keys(config("calling.tags.$group")))];
        }
        $data = $request->validate($rules, ['answers.*.required' => __('Please answer every statement.')]);
        $answers = array_map('intval', array_intersect_key($data['answers'], config('calling.questions')));
        $scores = $score->rank($answers);
        [$primary, $secondary] = array_keys($scores);
        CallingAssessment::create(['user_id' => $request->user()->id, 'raw_answers' => $answers, 'category_scores' => $scores, 'top_primary' => $primary, 'top_secondary' => $secondary, 'completed_at' => now()]
            + collect(self::TAGS)->mapWithKeys(fn ($column, $group) => [$column => array_values($data[$group])])->all());

        return $this->done(__('Saved'));
    }

    public function destroy(Request $request, CallingAssessment $assessment)
    {
        abort_unless($assessment->user_id === $request->user()->id, 404);
        $assessment->delete();

        return $this->done(__('Removed'));
    }

    /** Each member's latest result: everyone for administrators, their own department for its leader. */
    public function members(Request $request)
    {
        $me = $request->user();
        abort_unless($me->seesGiftings(), 403);
        $users = User::active()->when(! $me->isAdmin(), fn ($q) => $q->where('department_id', $me->department_id))->orderBy('name')->get(['id', 'name', 'phone', 'department_id', 'position']);
        $latest = CallingAssessment::whereIn('user_id', $users->pluck('id'))->orderBy('completed_at')->orderBy('id')->get()->keyBy('user_id');
        [$done, $missing] = $users->partition(fn ($u) => isset($latest[$u->id]));

        return $this->words() + [
            'everyone' => $me->isAdmin(),
            // Life experiences can be personal, so only administrators see them.
            'members' => $done->map(fn ($u) => $u->toArray() + ['result' => collect($this->row($latest[$u->id]))->except($me->isAdmin() ? ['id'] : ['id', 'experiences'])])->values(),
            'missing' => $missing->pluck('name')->values(),
        ];
    }

    private function row(CallingAssessment $a): array
    {
        // A list keeps the order; Postgres sorts the keys of a JSON object its own way.
        $scores = collect(array_keys(config('calling.categories')))->filter(fn ($k) => isset($a->category_scores[$k]))
            ->map(fn ($k) => ['key' => $k, 'percent' => $a->category_scores[$k]])->sortByDesc('percent')->values();

        return ['id' => $a->id, 'date' => $a->completed_at->toDateString(), 'primary' => $a->top_primary, 'secondary' => $a->top_secondary, 'scores' => $scores]
            + collect(self::TAGS)->map(fn ($column) => $a->$column)->all();
    }

    private function words(): array
    {
        return ['categories' => config('calling.categories'), 'tags' => config('calling.tags')];
    }
}
