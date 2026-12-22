<?php

namespace App\Services;

use App\Models\Attempt;
use App\Models\Question;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AnswerWriter
{
    public function upsert(Attempt $attempt, array $answer): void
    {
        $question = Question::query()
            ->whereKey($answer['question_id'])
            ->where('quiz_id', $attempt->quiz_id)
            ->first();

        if (! $question) {
            throw ValidationException::withMessages(['question_id' => 'The question does not belong to this quiz.']);
        }

        $optionId = $answer['option_id'] ?? null;
        if ($optionId !== null && ! $question->options()->whereKey($optionId)->exists()) {
            throw ValidationException::withMessages(['option_id' => 'The option does not belong to this question.']);
        }

        $now = now();
        DB::table('student_answers')->upsert([[
            'attempt_id' => $attempt->id,
            'question_id' => $question->id,
            'option_id' => $optionId,
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['attempt_id', 'question_id'], ['option_id', 'updated_at']);
    }
}
