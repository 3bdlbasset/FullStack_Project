<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Enums\QuizStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\QuizResource;
use App\Models\Quiz;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DuplicateQuizController extends Controller
{
    public function __invoke(Quiz $quiz): JsonResponse
    {
        $this->authorize('view', $quiz);

        $copy = DB::transaction(function () use ($quiz): Quiz {
            $duplicate = $quiz->replicate(['created_at', 'updated_at']);
            $duplicate->title = Str::limit('Copy of '.$quiz->title, 255, '');
            $duplicate->start_date = null;
            $duplicate->end_date = null;
            $duplicate->status = QuizStatus::Draft;
            $duplicate->save();
            $duplicate->classrooms()->syncWithPivotValues($quiz->classrooms()->pluck('classrooms.id')->all(), ['assigned_at' => now()]);

            foreach ($quiz->questions()->with('options')->orderBy('id')->get() as $question) {
                $questionCopy = $question->replicate(['created_at', 'updated_at']);
                $questionCopy->quiz_id = $duplicate->id;
                $questionCopy->save();

                foreach ($question->options as $option) {
                    $optionCopy = $option->replicate(['created_at', 'updated_at']);
                    $optionCopy->question_id = $questionCopy->id;
                    $optionCopy->save();
                }
            }

            return $duplicate->load('questions.options')->loadCount(['questions', 'attempts']);
        });

        return (new QuizResource($copy->load('classrooms:id,name')))->response()->setStatusCode(201);
    }
}
