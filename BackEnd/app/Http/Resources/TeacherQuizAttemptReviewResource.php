<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherQuizAttemptReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $attempt = $this->resource;
        $totalPoints = (float) $attempt->total_points_value;
        $score = $attempt->score === null ? null : (float) $attempt->score;
        $questions = $attempt->quiz->questions->map(function ($question) use ($attempt): array {
            $answer = $attempt->studentAnswers->firstWhere('question_id', $question->id);
            $selected = $answer?->option;
            $correct = $question->options->firstWhere('is_correct', true);
            $isCorrect = (bool) ($selected?->is_correct ?? false);

            return [
                'question_id' => $question->id,
                'question_text' => $question->question_text,
                'points' => (float) $question->points,
                'selected_option' => $selected ? ['id' => $selected->id, 'option_text' => $selected->option_text] : null,
                'correct_option' => $correct ? ['id' => $correct->id, 'option_text' => $correct->option_text] : null,
                'is_correct' => $isCorrect,
                'points_earned' => $isCorrect ? (float) $question->points : 0.0,
            ];
        });

        return [
            'id' => $attempt->id,
            'quiz' => ['id' => $attempt->quiz->id, 'title' => $attempt->quiz->title],
            'student' => ['id' => $attempt->student->id, 'name' => $attempt->student->name, 'email' => $attempt->student->email],
            'status' => $attempt->status->value,
            'score' => $score,
            'total_points' => $totalPoints,
            'percentage' => $attempt->status->value === 'in_progress'
                ? null
                : ($totalPoints > 0 ? round(($score / $totalPoints) * 100, 2) : 0.0),
            'started_at' => $attempt->started_at?->toISOString(),
            'submitted_at' => $attempt->submitted_at?->toISOString(),
            'duration_seconds' => $attempt->status->value === 'in_progress' || ! $attempt->submitted_at
                ? null
                : max(0, $attempt->started_at->diffInSeconds($attempt->submitted_at)),
            'questions' => $questions,
        ];
    }
}
