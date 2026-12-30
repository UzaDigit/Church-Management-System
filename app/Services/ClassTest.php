<?php

namespace App\Services;

use App\Models\Lesson;
use App\Models\Notice;
use App\Models\PreTest;
use App\Models\StudyClass;
use App\Models\TestAttempt;
use App\Models\TestResult;
use App\Models\User;
use App\Support\Operating;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The test of a class: questions from every lesson, marked at once. The questions are the class's own (study_classes.test) or the ready ones (config/tests.php).
 * A question: week, sw, en, answers_sw, answers_en; the first answer is the right one. A student may try as often as he needs until he passes, and every try
 * brings other questions in another order. Before the class the same bank gives a test taken once (PreTest), which Improvement compares with the first try. After passing he sees the right answers; before that only which of his were wrong.
 */
class ClassTest
{
    /** Passing the test is needed to graduate, together with the lessons (ClassProgress::settle, User::setWeeks). The journey may be passed in any of its classes. */
    public static function passed(User $user, ?StudyClass $class = null): bool
    {
        return TestResult::where('user_id', $user->id)->whereNotNull('passed_at')->when($class, fn ($q) => $q->where('study_class_id', $class->id), fn ($q) => $q->whereIn('study_class_id', StudyClass::where('kind', 'journey')->select('id')))->exists();
    }

    public static function pass(): int { return (int) Operating::get('test_pass'); }

    public function ready(StudyClass $class): array
    {
        $key = $class->isJourney() ? 'journey' : $class->ready;

        return collect($key ? config("tests.$key") ?? [] : [])->flatMap(fn ($lesson, $i) => array_map(fn ($q) => ['week' => $i + 1, 'sw' => $q[0], 'en' => $q[1], 'answers_sw' => $q[2], 'answers_en' => $q[3]], $lesson))->all();
    }

    /** In the order of the lessons. */
    public function questions(StudyClass $class): array { return collect($class->test ?? $this->ready($class))->where('week', '<=', $class->lessons)->sortBy('week')->values()->all(); }

    /** How many questions one try has. */
    public function size(StudyClass $class): int { return collect($this->questions($class))->countBy('week')->sum(fn ($n) => min($n, (int) Operating::get('test_each'))); }

    public function tidy(array $questions): array
    {
        return array_map(function ($q) {
            $sw = array_map('trim', array_values($q['answers_sw']));
            $en = array_values($q['answers_en'] ?? []);

            // Without its English words, an English reader gets the Swahili ones.
            return ['week' => (int) $q['week'], 'sw' => trim($q['sw']), 'en' => trim($q['en'] ?? '') ?: null, 'answers_sw' => $sw, 'answers_en' => array_map(fn ($i) => trim($en[$i] ?? '') ?: null, array_keys($sw))];
        }, $questions);
    }

    /** Lessons without a question. */
    public function missing(StudyClass $class): array { return array_values(array_diff(range(1, $class->lessons), array_column($this->questions($class), 'week'))); }

    public function lessons(StudyClass $class): array
    {
        $usual = Lesson::get()->keyBy('week');

        return $class->weeks->map(fn ($w) => ['week' => $w->week] + collect($w->setRelation('studyClass', $class)->words($usual))->only(['title_sw', 'title_en'])->all())->all();
    }

    /** After the last lesson, or for someone who has taken them all. */
    public function isReady(StudyClass $class, int $taken = 0): bool { return $class->test_open && ($taken >= $class->lessons || $class->isFinishing()); }

    public function isFor(StudyClass $class, User $user): bool
    {
        return $user->isActive() && $class->students()->whereKey($user->id)->exists() && $this->isReady($class, count(ClassProgress::taken($class, [$user->id])[$user->id] ?? [])) && $this->questions($class) !== [];
    }

    private function version(array $all): string { return md5(json_encode($all)); }

    /**
     * The sheet of the try under way. It is drawn once, so opening the page again does not change it; after the answers are sent, the next try gets another one.
     * Some questions of every lesson (operating rule 'test_each'), first those that were not in the try before, and all of it in a new order.
     */
    public function sheet(StudyClass $class, User $user): array
    {
        $all = $this->questions($class);
        $row = TestResult::firstOrCreate(['study_class_id' => $class->id, 'user_id' => $user->id])->refresh();
        if (($row->sheet['version'] ?? null) !== $this->version($all)) {
            // The first time, those of the test before the class are the ones already seen.
            $before = array_column($row->result ?? PreTest::where(['study_class_id' => $class->id, 'user_id' => $user->id])->first()?->result ?? [], 'sw');
            $row->update(['sheet' => $this->draw($all, $before)]);
        }

        return ['version' => $row->sheet['key'], 'pass' => self::pass(), 'lessons' => $this->lessons($class), 'questions' => $this->shown($all, $row->sheet)];
    }

    private function draw(array $all, array $before = []): array
    {
        $drawn = collect($all)->map(fn ($q, $i) => ['i' => $i, 'week' => $q['week'], 'seen' => in_array($q['sw'], $before, true)])->shuffle()->sortBy(fn ($x) => (int) $x['seen'])
            ->groupBy('week')->flatMap(fn ($some) => $some->take((int) Operating::get('test_each')))->shuffle();

        return ['version' => $this->version($all), 'key' => bin2hex(random_bytes(8)), 'rows' => $drawn->map(fn ($x) => [$x['i'], collect(array_keys($all[$x['i']]['answers_sw']))->shuffle()->all()])->values()->all()];
    }

    /** The questions of a sheet as the student sees them, without saying which answer is right. */
    private function shown(array $all, array $sheet): array
    {
        return array_map(fn ($r) => ['sw' => $all[$r[0]]['sw'], 'en' => $all[$r[0]]['en'] ?? $all[$r[0]]['sw'], 'answers' => array_map(fn ($k) => ['sw' => $all[$r[0]]['answers_sw'][$k], 'en' => $all[$r[0]]['answers_en'][$k] ?? $all[$r[0]]['answers_sw'][$k]], $r[1])], $sheet['rows']);
    }

    /** Marks the sheet that was drawn for this person. $answers: the place of the chosen answer, for each question in the order of the sheet. */
    public function mark(StudyClass $class, User $user, string $key, array $answers): TestResult
    {
        return DB::transaction(function () use ($class, $user, $key, $answers) {
            $all = $this->questions($class);
            $row = TestResult::where(['study_class_id' => $class->id, 'user_id' => $user->id])->lockForUpdate()->first();
            abort_if($row?->passed_at, 409, __('You have already passed this test.'));
            [$rows, $percent] = $this->grade($all, $row?->sheet, $key, $answers);
            $row->update(['best' => max($percent, $row->best), 'last' => $percent, 'tries' => $row->tries + 1, 'result' => $rows, 'sheet' => null, 'passed_at' => $percent >= self::pass() ? now() : null]
                + ($row->tries ? [] : ['first' => $percent, 'first_result' => $rows, 'first_at' => now()]));
            TestAttempt::create(['study_class_id' => $class->id, 'user_id' => $user->id, 'number' => $row->tries, 'percent' => $percent, 'passed' => $row->passed_at !== null, 'taken_at' => now()]);
            $row->passed_at && $this->graduate($class, $user);

            return $row;
        });
    }

    /** @return array{0: array, 1: int} every question with what was answered, and the percent */
    private function grade(array $all, ?array $sheet, string $key, array $answers): array
    {
        abort_unless(($sheet['key'] ?? null) === $key && $sheet['version'] === $this->version($all), 409, __('The questions have changed. Open the test again.'));
        if (count($answers) !== count($sheet['rows'])) {
            throw ValidationException::withMessages(['answers' => __('Please answer every question.')]);
        }
        $rows = [];
        foreach ($sheet['rows'] as $n => [$i, $order]) {
            $q = $all[$i];
            $mine = $order[$answers[$n] ?? -1] ?? null;
            // The words are kept, so an old result still reads right after a question is changed.
            $rows[] = ['week' => $q['week'], 'sw' => $q['sw'], 'en' => $q['en'], 'ok' => $mine === 0, 'mine' => $mine === null ? null : [$q['answers_sw'][$mine], $q['answers_en'][$mine] ?? null], 'right' => [$q['answers_sw'][0], $q['answers_en'][0] ?? null]];
        }

        return [$rows, (int) floor(count(array_filter($rows, fn ($r) => $r['ok'])) * 100 / count($rows))];
    }

    /** Tests this member can take now, for the home page. */
    public function waiting(User $user): array
    {
        $out = [];
        foreach (StudyClass::whereHas('students', fn ($q) => $q->whereKey($user->id))->where(fn ($q) => $q->where('is_open', true)->orWhere('test_open', true))->get() as $class) {
            $taken = count(ClassProgress::taken($class, [$user->id])[$user->id] ?? []);
            $row = ['id' => $class->id, 'name' => $class->name, 'name_en' => $class->name_en];
            if ($this->isForPre($class, $user, $taken) && ! PreTest::where(['study_class_id' => $class->id, 'user_id' => $user->id])->whereNotNull('taken_at')->exists()) {
                $out[] = $row + ['pre' => true];
            } elseif ($this->isReady($class, $taken) && ! self::passed($user, $class)) {
                $out[] = $row + ['pre' => false];
            }
        }

        return $out;
    }

    // ---------- Before the class ----------

    /** The test before a class may still be taken by someone who has had one lesson, for those who joined on that day. */
    public const PRE_UNTIL = 1;

    /** The switch of the administrator, once it was pressed. Until then it opens by itself a week before the class starts (config/operating.php), when every lesson has a question. */
    public function preOpen(StudyClass $class): bool
    {
        return $class->pre_open ?? ($class->is_open && ($day = $class->preTestDay()) !== null && $day <= now()->toDateString() && ! $this->missing($class));
    }

    /** For the pages of the administrator: open or not, whether by hand, and the day it opens by itself. */
    public function preState(StudyClass $class): array { return ['pre_open' => $this->preOpen($class), 'pre_own' => $class->pre_open !== null, 'pre_day' => $class->preTestDay()]; }

    /** Each day: the tests that opened by themselves, told once to the students. */
    public function tellOpened(): void
    {
        foreach (StudyClass::where('is_open', true)->whereNull('pre_open')->whereNull('pre_told_on')->get() as $class) {
            if ($this->preOpen($class) && StudyClass::whereKey($class->id)->whereNull('pre_told_on')->update(['pre_told_on' => now()->toDateString()])) {
                $this->tellPre($class);
            }
        }
    }

    /** Once, by a student who has hardly begun. */
    public function isForPre(StudyClass $class, User $user, ?int $taken = null): bool
    {
        return $this->preOpen($class) && $class->is_open && $user->isActive() && $class->students()->whereKey($user->id)->exists() && ($taken ?? count(ClassProgress::taken($class, [$user->id])[$user->id] ?? [])) <= self::PRE_UNTIL
            && $this->questions($class) !== [] && ! TestResult::where(['study_class_id' => $class->id, 'user_id' => $user->id])->where('tries', '>', 0)->exists();
    }

    public function preSheet(StudyClass $class, User $user): array
    {
        $all = $this->questions($class);
        $row = PreTest::firstOrCreate(['study_class_id' => $class->id, 'user_id' => $user->id])->refresh();
        if (($row->sheet['version'] ?? null) !== $this->version($all)) {
            $row->update(['sheet' => $this->draw($all)]);
        }

        return ['version' => $row->sheet['key'], 'lessons' => $this->lessons($class), 'questions' => $this->shown($all, $row->sheet)];
    }

    public function preMark(StudyClass $class, User $user, string $key, array $answers): PreTest
    {
        return DB::transaction(function () use ($class, $user, $key, $answers) {
            $row = PreTest::where(['study_class_id' => $class->id, 'user_id' => $user->id])->lockForUpdate()->first();
            abort_if($row?->taken_at, 409, __('You have already taken this test. It is taken once.'));
            [$rows, $percent] = $this->grade($this->questions($class), $row?->sheet, $key, $answers);
            $row->update(['percent' => $percent, 'result' => $rows, 'sheet' => null, 'taken_at' => now()]);

            return $row;
        });
    }

    /** The mark and every answer. It spoils nothing: the first try after the class asks the other questions, and only that try is compared. */
    public function preResult(?PreTest $row): ?array
    {
        return $row?->taken_at ? ['percent' => $row->percent, 'right' => count(array_filter($row->result, fn ($r) => $r['ok'])), 'total' => count($row->result), 'on' => $row->taken_at->toDateString(), 'rows' => $row->result] : null;
    }

    /** Students who have not begun hear that the test before the class is open. */
    public function tellPre(StudyClass $class): void
    {
        $ids = $class->students()->pluck('users.id')->diff(PreTest::where('study_class_id', $class->id)->whereNotNull('taken_at')->pluck('user_id'));
        $began = array_keys(array_filter(ClassProgress::taken($class, $ids), fn ($weeks) => count($weeks) > self::PRE_UNTIL));
        Notice::send($ids->diff($began), 'Before '.$class->english().' begins, take a short test, once. After the class you will see how much you have learned.', 'Kabla ya '.$class->name.' kuanza, fanya jaribio fupi, mara moja. Baada ya darasa utaona ulivyojifunza.', 'classes', 'class_test', self: true);   // also whoever opened the app when the daily work ran
    }

    /** Whoever has enough lessons and has now passed graduates at once. */
    private function graduate(StudyClass $class, User $user): void
    {
        $progress = app(ClassProgress::class);
        $user = $user->fresh();
        $class->isJourney() ? $progress->update($user, $user->weeks_completed) : $progress->settle($class, $user);
    }

    /** After the pass mark was lowered: those whose best is now enough have passed. */
    public function again(): void
    {
        foreach (TestResult::with('user')->whereNull('passed_at')->where('tries', '>', 0)->where('best', '>=', self::pass())->get() as $row) {
            $row->update(['passed_at' => now(), 'sheet' => null]);
            $this->graduate(StudyClass::findOrFail($row->study_class_id), $row->user);
        }
    }

    /** What the student sees. */
    public function result(StudyClass $class, ?TestResult $row): ?array
    {
        if (! $row?->tries) {
            return null;
        }
        $passed = $row->passed_at !== null;

        return ['percent' => $row->last, 'best' => $row->best, 'tries' => $row->tries, 'passed' => $passed, 'pass' => self::pass(), 'right' => count(array_filter($row->result, fn ($r) => $r['ok'])), 'total' => count($row->result), 'on' => $row->updated_at->toDateString(),
            'rows' => array_map(fn ($r) => $passed ? $r : array_diff_key($r, ['right' => 1]), $row->result)];
    }

    /** Lessons with a wrong answer the last time. */
    public function weak(TestResult $row): array { return array_values(array_unique(array_column(array_filter($row->result ?? [], fn ($r) => ! $r['ok']), 'week'))); }

    /** The students who have not passed hear that they may take it. */
    public function tell(StudyClass $class): void
    {
        $done = TestResult::where('study_class_id', $class->id)->whereNotNull('passed_at')->pluck('user_id');
        Notice::send($class->students()->pluck('users.id')->diff($done), 'The test of '.$class->english().' is open. Pass mark: '.self::pass().'%.', 'Jaribio la '.$class->name.' limefunguliwa. Alama ya kufaulu: '.self::pass().'%.', 'classes', 'class_test');
    }
}
