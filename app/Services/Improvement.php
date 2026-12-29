<?php

namespace App\Services;

use App\Models\PreTest;
use App\Models\StudyClass;
use App\Models\TestResult;
use Illuminate\Support\Collection;

/**
 * What students learned in a class: the test before it against the first try of the test after it. Both ask about every lesson, with other questions.
 * The best mark is shown too, but it is not what is compared: it may come after many tries.
 */
class Improvement
{
    /** @return Collection<int, array> those who took both, one row for each; $first narrows the tries (a period) */
    public function pairs(iterable $classes, ?callable $first = null): Collection
    {
        $before = PreTest::with('user:id,name')->whereIn('study_class_id', $classes)->whereNotNull('taken_at')->get()->keyBy(fn ($p) => "$p->study_class_id-$p->user_id");

        return TestResult::whereIn('study_class_id', $classes)->whereNotNull('first')->when($first, $first)->get()
            ->filter(fn ($r) => $before->has("$r->study_class_id-$r->user_id"))->map(function ($r) use ($before) {
                $p = $before["$r->study_class_id-$r->user_id"];

                return ['class' => $r->study_class_id, 'user' => $r->user_id, 'name' => $p->user->name, 'before' => $p->percent, 'after' => $r->first, 'change' => $r->first - $p->percent, 'best' => $r->best, 'before_rows' => $p->result, 'after_rows' => $r->first_result];
            })->sortByDesc('change')->values();
    }

    /** Percent right in each lesson, before and after. */
    public function lessons(Collection $pairs): array
    {
        $by = fn (string $key) => $pairs->flatMap(fn ($p) => $p[$key] ?? [])->groupBy('week')->map(fn ($rows) => (int) round($rows->where('ok', true)->count() * 100 / $rows->count()));
        [$before, $after] = [$by('before_rows'), $by('after_rows')];

        return $before->keys()->intersect($after->keys())->sort()->map(fn ($w) => ['week' => $w, 'before' => $before[$w], 'after' => $after[$w], 'change' => $after[$w] - $before[$w]])->values()->all();
    }

    /** For the student himself. */
    public function of(StudyClass $class, int $user): ?array
    {
        $pair = $this->pairs([$class->id], fn ($q) => $q->where('user_id', $user));

        return $pair->isEmpty() ? null : collect($pair[0])->only(['before', 'after', 'change', 'best'])->all() + ['lessons' => $this->lessons($pair)];
    }

    /** Points up or down, always with the sign. */
    public static function sign(int $n): string { return $n > 0 ? "+$n" : (string) $n; }

    /** @return array{0: array, 1: array} the cards of these pairs and how many moved which way */
    public function cards(Collection $pairs): array
    {
        $avg = fn ($k) => (int) round($pairs->avg($k) ?? 0);

        return [['Took both tests', 'Waliofanya yote mawili', $pairs->count(), null], ['Average before the class, %', 'Wastani kabla ya darasa, %', $avg('before'), null], ['Average after the class, %', 'Wastani baada ya darasa, %', $avg('after'), null], ['Change, points', 'Mabadiliko, alama', self::sign($avg('after') - $avg('before')), null],
            ['Improved', 'Walioboreka', $pairs->where('change', '>', 0)->count(), null], ['Stayed the same', 'Waliobaki palepale', $pairs->where('change', 0)->count(), null], ['Went down', 'Walioshuka', $pairs->where('change', '<', 0)->count(), null]];
    }

    private const NOTE = ['The test before the class is taken once. It is compared with the first try of the test after the class, which has other questions on the same lessons.', 'Jaribio la kabla ya darasa hufanywa mara moja. Linalinganishwa na jaribio la kwanza baada ya darasa, lenye maswali mengine ya masomo yaleyale.'];

    /** The comparison of one class, as blocks (FigureBlocks.vue and the Word file). */
    public function report(StudyClass $class, array $lessons): array
    {
        $pairs = $this->pairs([$class->id]);
        $names = collect($lessons)->keyBy('week');
        $pre = PreTest::where('study_class_id', $class->id)->whereNotNull('taken_at')->count();
        $block = fn ($key, $en, $sw, $cards, $head, $rows, $note = null) => ['key' => $key, 'title' => [$en, $sw], 'cards' => $cards, 'head' => $head, 'rows' => collect($rows)->values()->all(), 'note' => $note];

        return [
            $block('improved', 'Before and after the class', 'Kabla na baada ya darasa', [['Students', 'Wanafunzi', $class->students()->count(), null], ['Took the test before', 'Waliofanya jaribio la kabla', $pre, null], ...($pairs->isEmpty() ? [] : $this->cards($pairs))], [], [], self::NOTE),
            ...($pairs->isEmpty() ? [] : [
                $block('lessons', 'Lesson by lesson, percent right', 'Somo kwa somo, asilimia ya majibu sahihi', [], [['Lesson', 'Somo'], ['Before', 'Kabla'], ['After', 'Baada'], ['Change', 'Mabadiliko']], collect($this->lessons($pairs))->map(fn ($l) => [["{$l['week']}. ".($names[$l['week']]['title_en'] ?? ''), "{$l['week']}. ".($names[$l['week']]['title_sw'] ?? '')], $l['before'], $l['after'], self::sign($l['change'])])),
                $block('students', 'Each student', 'Kila mwanafunzi', [], [['Student', 'Mwanafunzi'], ['Before, %', 'Kabla, %'], ['After, %', 'Baada, %'], ['Change', 'Mabadiliko'], ['Best mark, %', 'Alama ya juu, %']], $pairs->map(fn ($p) => [$p['name'], $p['before'], $p['after'], self::sign($p['change']), $p['best']])),
            ]),
        ];
    }

    /** All the classes in a period, for the KDTC report and the analytics. */
    public function classes(callable $first): array
    {
        $pairs = $this->pairs(StudyClass::pluck('id'), $first);
        $classes = StudyClass::whereIn('id', $pairs->pluck('class')->unique())->get()->keyBy('id');

        return ['key' => 'improved', 'title' => ['Before and after the classes', 'Kabla na baada ya madarasa'], 'cards' => $pairs->isEmpty() ? [] : $this->cards($pairs), 'head' => [['Class', 'Darasa'], ['Students', 'Wanafunzi'], ['Before, %', 'Kabla, %'], ['After, %', 'Baada, %'], ['Change', 'Mabadiliko'], ['Improved', 'Walioboreka']],
            'rows' => $pairs->groupBy('class')->map(fn ($g, $id) => [[$classes[$id]->english(), $classes[$id]->name], $g->count(), $b = (int) round($g->avg('before')), $a = (int) round($g->avg('after')), self::sign($a - $b), $g->where('change', '>', 0)->count()])->values()->all(), 'note' => $pairs->isEmpty() ? null : self::NOTE];
    }
}
