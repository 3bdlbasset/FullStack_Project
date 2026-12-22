<?php

namespace App\Services;

use App\Models\Question;
use App\Models\Quiz;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class QuestionService
{
    public function create(Quiz $quiz, array $data): Question
    {
        return DB::transaction(function () use ($quiz, $data): Question {
            $question = $quiz->questions()->create([
                'question_text' => $data['question_text'],
                'points' => $data['points'] ?? 1,
            ]);
            $question->options()->createMany($data['options']);

            return $question->load('options');
        });
    }

    public function update(Question $question, array $data): Question
    {
        return DB::transaction(function () use ($question, $data): Question {
            $question->fill(Arr::only($data, ['question_text', 'points']))->save();

            if (array_key_exists('options', $data)) {
                $question->options()->delete();
                $question->options()->createMany($data['options']);
            }

            return $question->load('options');
        });
    }
}
