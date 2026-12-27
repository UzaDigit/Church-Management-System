<?php

namespace App\Services;

class CallingScore
{
    /**
     * Percent of the highest possible answer in each category, highest first. With answers from 1 to 5 the lowest possible is 20.
     * Equal scores keep the order of config/calling.php.
     *
     * @param array<string, int> $answers
     * @return array<string, int>
     */
    public function rank(array $answers): array
    {
        $given = [];
        foreach (config('calling.questions') as $id => $question) {
            $value = (int) ($answers[$id] ?? 0);
            if ($value >= 1 && $value <= 5) {
                $given[$question['category']][] = $value;
            }
        }
        $scores = [];
        foreach (array_keys(config('calling.categories')) as $category) {
            if (isset($given[$category])) {
                $scores[$category] = (int) round(array_sum($given[$category]) / (count($given[$category]) * 5) * 100);
            }
        }
        arsort($scores);   // stable since PHP 8

        return $scores;
    }
}
