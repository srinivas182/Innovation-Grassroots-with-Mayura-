<?php

namespace App\Modules\Learning\Actions;

use App\Modules\Learning\Models\Lesson;
use App\Modules\Learning\Models\QuizQuestion;

/** Marks quiz answers and explains each one. 70% passes. */
class GradeQuiz
{
    public const PASS_MARK = 70;

    /**
     * @param  array<int|string, int|string|null>  $answers  question id => chosen option index
     * @return array{score: int, passed: bool, results: list<array{id: int, chosen: int|null, correct: int, isCorrect: bool, explanation: string|null}>}
     */
    public function handle(Lesson $lesson, array $answers): array
    {
        $results = $lesson->questions->map(function (QuizQuestion $q) use ($answers): array {
            $chosen = isset($answers[$q->id]) ? (int) $answers[$q->id] : null;

            return [
                'id' => $q->id,
                'chosen' => $chosen,
                'correct' => $q->correct_option,
                'isCorrect' => $chosen === $q->correct_option,
                'explanation' => $q->explanation,
            ];
        })->values()->all();

        $total = max(count($results), 1);
        $score = (int) round(count(array_filter($results, fn (array $r): bool => $r['isCorrect'])) / $total * 100);

        return ['score' => $score, 'passed' => $score >= self::PASS_MARK, 'results' => $results];
    }
}
