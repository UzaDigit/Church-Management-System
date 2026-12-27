<?php

namespace App\Services;

/** Invented people, so a member can see what the result looks like and a leader what the overview looks like. Never saved. */
class CallingSample
{
    public function __construct(private CallingScore $score) {}

    /** One member who answered every statement, scored by the same rules as everyone else. */
    public function member(): array
    {
        $answers = ['q1' => 2, 'q2' => 3, 'q3' => 3, 'q4' => 4, 'q5' => 3, 'q6' => 4, 'q7' => 3, 'q8' => 4, 'q9' => 2, 'q10' => 5, 'q11' => 4, 'q12' => 3, 'q13' => 5, 'q14' => 4, 'q15' => 5, 'q16' => 2, 'q17' => 3, 'q18' => 2, 'q19' => 4, 'q20' => 4, 'q21' => 3];

        return ['name' => 'Neema Mfano', 'answers' => $answers, 'result' => $this->result($answers, ['youth', 'discipleship'], ['speaking', 'counseling'], ['mentoring', 'renewal'])];
    }

    /** Twelve members with mixed results, the same every time. */
    public function members(): array
    {
        $names = ['Asha', 'Baraka', 'Catherine', 'Daudi', 'Esther', 'Furaha', 'Gideoni', 'Happiness', 'Imani', 'Juma', 'Lilian', 'Musa'];
        $gifts = ['teaching', 'service', 'shepherd', 'leadership', 'service', 'evangelistic', 'teaching', 'shepherd', 'prophetic', 'service', 'shepherd', 'apostolic'];
        $tags = collect(config('calling.tags'))->map(fn ($g) => array_keys($g));
        $rows = [];
        foreach ($names as $i => $name) {
            $second = $gifts[($i + 5) % 12];
            $answers = [];
            foreach (array_values(config('calling.questions')) as $n => $q) {
                $answers['q'.($n + 1)] = $q['category'] === $gifts[$i] ? 5 - ($n % 3 === 1 ? 1 : 0) : ($q['category'] === $second ? 4 : 2 + ($n * 3 + $i) % 2);
            }
            $rows[] = ['id' => -$i - 1, 'name' => "$name Mfano", 'phone' => null, 'department_id' => null, 'position' => 'member', 'locked' => false, 'result' => $this->result($answers,
                [$tags['heart'][$i % 8], $tags['heart'][($i * 3 + 1) % 8]], [$tags['abilities'][$i % 9]], [$tags['experiences'][$i % 6]])];
        }

        return $rows;
    }

    private function result(array $answers, array $heart, array $abilities, array $experiences): array
    {
        $scores = $this->score->rank($answers);
        [$primary, $secondary] = array_keys($scores);

        return ['id' => 0, 'date' => now()->toDateString(), 'primary' => $primary, 'secondary' => $secondary, 'locked' => false, 'scores' => collect($scores)->map(fn ($p, $k) => ['key' => $k, 'percent' => $p])->values()->all()]
            + compact('heart', 'abilities', 'experiences');
    }
}
