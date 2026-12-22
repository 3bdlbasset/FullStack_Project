<?php

namespace App\Services;

use App\Enums\QuizStatus;
use App\Models\Quiz;
use Illuminate\Support\Carbon;

class QuizPublisher
{
    /** @return array<string> */
    public function problems(Quiz $quiz): array
    {
        $quiz->loadMissing('questions.options');
        $problems = [];

        if ($quiz->questions->isEmpty()) {
            $problems[] = 'A quiz must contain at least one question.';
        }

        foreach ($quiz->questions as $question) {
            $optionCount = $question->options->count();
            if ($optionCount < 2 || $optionCount > 4) {
                $problems[] = "Question {$question->id} must have between 2 and 4 options.";
            }

            if ($question->options->where('is_correct', true)->count() !== 1) {
                $problems[] = "Question {$question->id} must have exactly one correct option.";
            }
        }

        if ($quiz->end_date && $quiz->end_date->isPast()) {
            $problems[] = 'The quiz end date is in the past.';
        }

        return $problems;
    }

    /** @return array<string> */
    public function publish(Quiz $quiz): array
    {
        $problems = $this->problems($quiz);
        if ($problems === []) {
            $quiz->update(['status' => QuizStatus::Published]);
        }

        return $problems;
    }

    public function unpublish(Quiz $quiz): void
    {
        $quiz->update(['status' => QuizStatus::Draft]);
    }
}
