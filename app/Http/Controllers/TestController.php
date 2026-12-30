<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\PreTest;
use App\Models\StudyClass;
use App\Models\TestResult;
use App\Models\User;
use App\Services\ClassTest;
use App\Services\Improvement;
use Illuminate\Http\Request;

/** The test of a class (App\Services\ClassTest). Students take it after the last lesson. The questions with their answers, the results and the comparison are only for administrators: a teacher is often a student too. */
class TestController extends Controller
{
    public function __construct(private ClassTest $test, private Improvement $improvement) {}

    /** For a student: the questions, and how the last one went. */
    public function show(Request $request, StudyClass $class)
    {
        $me = $request->user();
        abort_unless($this->test->isFor($class, $me), 403);
        $mine = $this->test->result($class, TestResult::where(['study_class_id' => $class->id, 'user_id' => $me->id])->first());

        // Whoever has passed gets no more questions.
        return ($mine['passed'] ?? false ? ['questions' => [], 'pass' => ClassTest::pass(), 'lessons' => $this->test->lessons($class)] : $this->test->sheet($class, $me)) + ['mine' => $mine, 'growth' => $this->improvement->of($class, $me->id)];
    }

    public function answer(Request $request, StudyClass $class)
    {
        $me = $request->user();
        abort_unless($this->test->isFor($class, $me), 403);
        $row = $this->test->mark($class, $me, ...$this->sent($request));

        return $this->done('', ['result' => $this->test->result($class, $row), 'growth' => $this->improvement->of($class, $me->id)]);
    }

    /** The test before the class: the questions, or the mark when it was taken. */
    public function pre(Request $request, StudyClass $class)
    {
        $me = $request->user();
        if ($mine = $this->test->preResult(PreTest::where(['study_class_id' => $class->id, 'user_id' => $me->id])->first())) {
            return ['questions' => [], 'lessons' => [], 'mine' => $mine];
        }
        abort_unless($this->test->isForPre($class, $me), 403, __('This test is closed for you: it is taken before the second lesson.'));

        return $this->test->preSheet($class, $me) + ['mine' => null];
    }

    public function answerPre(Request $request, StudyClass $class)
    {
        $me = $request->user();
        abort_unless($this->test->isForPre($class, $me), 403, __('This test is closed for you: it is taken before the second lesson.'));
        $row = $this->test->preMark($class, $me, ...$this->sent($request));

        return $this->done('', ['result' => $this->test->preResult($row)]);
    }

    /** @return array{0: string, 1: array} */
    private function sent(Request $request): array
    {
        $data = $request->validate(['version' => 'required|string', 'answers' => 'required|array|max:600', 'answers.*' => 'required|integer|min:0|max:9'], ['answers.required' => __('Please answer every question.'), 'answers.*.required' => __('Please answer every question.')]);

        return [$data['version'], array_values($data['answers'])];
    }

    /** Opens or closes the test before the class. Like the other one, it needs a question for every lesson. */
    public function openPre(Request $request, StudyClass $class)
    {
        abort_unless($request->user()->managesClasses(), 403);
        $on = $request->validate(['open' => 'present|nullable|boolean'])['open'];   // null: by itself again
        abort_if($on && ($missing = $this->test->missing($class)), 422, __('The test must cover every lesson. No question yet for: :n', ['n' => implode(', ', $missing ?? [])]));
        $was = $this->test->preOpen($class);
        $class->update(['pre_open' => $on]);
        $now = $this->test->preOpen($class);
        if ($was !== $now) {
            AuditEntry::record($now ? 'Opened the test before a class' : 'Closed the test before a class', $class->name);
            if ($now) {
                $class->update(['pre_told_on' => now()->toDateString()]);
                $this->test->tellPre($class);
            }
        }

        return $this->done(__('Saved'));
    }

    /** The page Tests: every open class with its two tests, open or closed, and its comparison. */
    public function comparison(Request $request)
    {
        abort_unless($request->user()->managesClasses(), 403);

        return StudyClass::where(fn ($q) => $q->where('is_open', true)->orWhereHas('preTests')->orWhereHas('testResults'))->withCount(['students', 'preTests as taken' => fn ($q) => $q->whereNotNull('taken_at'), 'testResults as after' => fn ($q) => $q->whereNotNull('first')])->orderByDesc('is_open')->orderByDesc('students_count')->orderBy('id')->get()
            ->map(fn ($c) => $c->only(['id', 'name', 'name_en', 'is_open', 'taken', 'after']) + $this->test->preState($c) + ['students' => $c->students_count, 'test_open' => (bool) $c->test_open, 'missing' => $this->test->missing($c), 'finishing' => $c->isFinishing(), 'blocks' => $c->taken + $c->after ? $this->improvement->report($c, $this->test->lessons($c)) : []]);
    }

    /** Opens or closes the test after the class, without touching its questions. */
    public function openAfter(Request $request, StudyClass $class)
    {
        abort_unless($request->user()->managesClasses(), 403);
        $on = $request->validate(['open' => 'required|boolean'])['open'];
        abort_if($on && ($missing = $this->test->missing($class)), 422, __('The test must cover every lesson. No question yet for: :n', ['n' => implode(', ', $missing ?? [])]));
        $was = (bool) $class->test_open;
        $class->update(['test_open' => $on]);
        if ($was !== $on) {
            AuditEntry::record($on ? 'Opened the test of a class' : 'Closed the test of a class', $class->name);
            $on && $class->isFinishing() && $this->test->tell($class);
        }

        return $this->done(__('Saved'));
    }

    /** The comparison of the class in Word. */
    public function word(Request $request, StudyClass $class, \App\Services\Papers $papers)
    {
        abort_unless($request->user()->managesClasses(), 403);
        $path = tempnam(sys_get_temp_dir(), 'kdtc');
        app(\App\Documents\ReportDocument::class)->improvement(app()->isLocale('sw') ? $class->name : $class->english(), $this->improvement->report($class, $this->test->lessons($class)), $path, $papers->signed('comparison', $papers->ofClass($class)));
        AuditEntry::record('Downloaded the comparison of a class', $class->name);

        return response()->download($path, 'KDTC-kabla-na-baada-'.$class->id.'.docx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])->deleteFileAfterSend();
    }

    /** Every question with its right answer, and how each student did. Never for a teacher, a leader or a member. */
    public function manage(Request $request, StudyClass $class)
    {
        abort_unless($request->user()->managesClasses(), 403);
        $rows = TestResult::where('study_class_id', $class->id)->get()->keyBy('user_id');
        $pre = PreTest::where('study_class_id', $class->id)->whereNotNull('taken_at')->pluck('percent', 'user_id');

        return $this->test->preState($class) + ['questions' => $this->test->questions($class), 'own' => $class->test !== null, 'open' => (bool) $class->test_open, 'growth' => $this->improvement->report($class, $this->test->lessons($class)), 'missing' => $this->test->missing($class), 'pass' => ClassTest::pass(), 'each' => (int) \App\Support\Operating::get('test_each'),
            'lessons' => $this->test->lessons($class),
            'students' => $class->students()->orderBy('name')->get(['users.id', 'name'])->map(fn ($s) => $s->only(['id', 'name']) + ['before' => $pre[$s->id] ?? null, 'best' => ($rows[$s->id]->tries ?? 0) ? $rows[$s->id]->best : null, 'tries' => $rows[$s->id]->tries ?? 0, 'passed' => (bool) ($rows[$s->id]->passed_at ?? null), 'weak' => isset($rows[$s->id]) ? $this->test->weak($rows[$s->id]) : []])];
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
        $missing && $class->pre_open && $class->pre_open = null;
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
        $class->update(['test' => null] + ($this->test->ready($class) ? [] : ['test_open' => false, 'pre_open' => null]));

        return $this->done(__('Saved'));
    }
}
