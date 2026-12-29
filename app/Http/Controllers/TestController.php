<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\Notice;
use App\Models\StudyClass;
use App\Models\TestResult;
use App\Models\User;
use App\Services\ClassTest;
use Illuminate\Http\Request;

/** The test of a class (App\Services\ClassTest). Students take it after the last lesson; teachers see the results; only an administrator writes and opens it. */
class TestController extends Controller
{
    public function __construct(private ClassTest $test) {}

    /** For a student: the questions, and how the last one went. */
    public function show(Request $request, StudyClass $class)
    {
        $me = $request->user();
        abort_unless($this->test->isFor($class, $me), 403);
        $mine = $this->test->result($class, TestResult::where(['study_class_id' => $class->id, 'user_id' => $me->id])->first());

        // Whoever has passed gets no more questions.
        return ($mine['passed'] ?? false ? ['questions' => [], 'pass' => ClassTest::pass(), 'lessons' => $this->test->lessons($class)] : $this->test->sheet($class, $me)) + ['mine' => $mine];
    }

    public function answer(Request $request, StudyClass $class)
    {
        $me = $request->user();
        abort_unless($this->test->isFor($class, $me), 403);
        $data = $request->validate(['version' => 'required|string', 'answers' => 'required|array|max:600', 'answers.*' => 'required|integer|min:0|max:9'], ['answers.required' => __('Please answer every question.'), 'answers.*.required' => __('Please answer every question.')]);
        $row = $this->test->mark($class, $me, $data['version'], array_values($data['answers']));

        return $this->done('', ['result' => $this->test->result($class, $row)]);
    }

    /** For those who teach: every question with its right answer, and how each student did. */
    public function manage(Request $request, StudyClass $class)
    {
        abort_unless($this->teaches($request->user(), $class), 403);
        $rows = TestResult::where('study_class_id', $class->id)->get()->keyBy('user_id');

        return ['questions' => $this->test->questions($class), 'own' => $class->test !== null, 'open' => (bool) $class->test_open, 'missing' => $this->test->missing($class), 'pass' => ClassTest::pass(), 'each' => (int) \App\Support\Operating::get('test_each'),
            'lessons' => $this->test->lessons($class),
            'students' => $class->students()->orderBy('name')->get(['users.id', 'name'])->map(fn ($s) => $s->only(['id', 'name']) + ['best' => ($rows[$s->id]->tries ?? 0) ? $rows[$s->id]->best : null, 'tries' => $rows[$s->id]->tries ?? 0, 'passed' => (bool) ($rows[$s->id]->passed_at ?? null), 'weak' => isset($rows[$s->id]) ? $this->test->weak($rows[$s->id]) : []])];
    }

    /** The questions, and whether the students may take it. It opens only when every lesson has at least one question. */
    public function save(Request $request, StudyClass $class)
    {
        abort_unless($request->user()->managesClasses(), 403);
        $data = $request->validate(['questions' => 'present|array|max:300', 'questions.*.week' => 'required|integer|min:1|max:'.$class->lessons, 'questions.*.sw' => 'required|string|max:400', 'questions.*.en' => 'nullable|string|max:400',
            'questions.*.answers_sw' => 'required|array|min:2|max:5', 'questions.*.answers_sw.*' => 'required|string|max:200', 'questions.*.answers_en' => 'nullable|array|max:5', 'questions.*.answers_en.*' => 'nullable|string|max:200', 'open' => 'required|boolean']);
        foreach ($data['questions'] as $i => $q) {
            if (count(array_unique(array_map(fn ($a) => mb_strtolower(trim($a)), $q['answers_sw']))) < count($q['answers_sw'])) {
                $this->refuse("questions.$i.answers_sw", __('Two answers are the same.'));
            }
        }
        $was = (bool) $class->test_open;
        $class->test = $this->test->tidy($data['questions']);
        $missing = $this->test->missing($class);
        if ($data['open'] && $missing) {
            $this->refuse('open', __('The test must cover every lesson. No question yet for: :n', ['n' => implode(', ', $missing)]));
        }
        $class->test_open = $data['open'];
        $class->save();
        if ($was !== $data['open']) {
            AuditEntry::record($data['open'] ? 'Opened the test of a class' : 'Closed the test of a class', $class->name);
            $data['open'] && $class->isFinishing() && $this->test->tell($class);
        }

        return $this->done(__('Saved'));
    }

    /** Back to the ready questions. */
    public function reset(Request $request, StudyClass $class)
    {
        abort_unless($request->user()->managesClasses(), 403);
        $class->update(['test' => null] + ($this->test->ready($class) ? [] : ['test_open' => false]));

        return $this->done(__('Saved'));
    }

    private function teaches(User $me, StudyClass $class): bool { return $class->weeks->contains(fn ($w) => $w->setRelation('studyClass', $class)->taughtBy($me)); }
}
