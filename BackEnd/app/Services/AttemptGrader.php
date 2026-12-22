<?php

namespace App\Services;

use App\Models\Attempt;
use Illuminate\Support\Facades\DB;

class AttemptGrader
{
    public function score(Attempt $attempt): float
    {
        $result = DB::table('student_answers')
            ->join('questions', 'questions.id', '=', 'student_answers.question_id')
            ->join('options', function ($join): void {
                $join->on('options.id', '=', 'student_answers.option_id')
                    ->on('options.question_id', '=', 'student_answers.question_id');
            })
            ->where('student_answers.attempt_id', $attempt->id)
            ->where('options.is_correct', true)
            ->sum('questions.points');

        return (float) $result;
    }

    public function totalPoints(Attempt $attempt): float
    {
        return (float) $attempt->quiz()->withSum('questions', 'points')->first()->questions_sum_points;
    }
}
