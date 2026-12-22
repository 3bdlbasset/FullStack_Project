<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Enums\QuizStatus;

class StudentAttemptResultResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $grader = app(\App\Services\AttemptGrader::class);
        $totalPoints = $grader->totalPoints($this->resource);
        $score = (float) $this->score;
        $quiz = $this->quiz;
        $attemptsUsed = $quiz->attempts()->where('student_id', $request->user()->id)->count();
        $attemptsRemaining = max(0, (int) $quiz->max_attempts - $attemptsUsed);
        $now = now();
        $available = $quiz->status === QuizStatus::Published
            && (! $quiz->start_date || $quiz->start_date->lte($now))
            && (! $quiz->end_date || $quiz->end_date->gte($now));
        $result = [
            'quiz' => ['id' => $quiz->id, 'title' => $quiz->title],
            'max_attempts' => (int) $quiz->max_attempts,
            'attempts_remaining' => $attemptsRemaining,
            'can_retry' => $available && $attemptsRemaining > 0,
            'score' => $score,
            'total_points' => $totalPoints,
            'percentage' => $totalPoints > 0 ? round(($score / $totalPoints) * 100, 2) : 0.0,
            'status' => $this->status->value,
            'submitted_at' => $this->submitted_at?->toISOString(),
        ];

        if (! $this->quiz->show_corrections) {
            return $result;
        }

        return [
            ...$result,
            'questions' => $this->quiz->questions->map(function ($question): array {
                $answer = $this->studentAnswers->firstWhere('question_id', $question->id);
                $correct = $question->options->firstWhere('is_correct', true);
                $selected = $answer?->option;

                return [
                    'question_id' => $question->id,
                    'question_text' => $question->question_text,
                    'points' => (float) $question->points,
                    'selected_option' => $selected ? [
                        'id' => $selected->id,
                        'option_text' => $selected->option_text,
                    ] : null,
                    'correct_option' => $correct ? [
                        'id' => $correct->id,
                        'option_text' => $correct->option_text,
                    ] : null,
                    'is_correct' => (bool) ($selected?->is_correct ?? false),
                ];
            }),
        ];
    }
}
