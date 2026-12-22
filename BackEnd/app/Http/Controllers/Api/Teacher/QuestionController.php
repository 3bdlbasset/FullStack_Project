<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreQuestionRequest;
use App\Http\Requests\UpdateQuestionRequest;
use App\Http\Resources\QuestionResource;
use App\Models\Question;
use App\Models\Quiz;
use App\Services\QuestionService;
use Illuminate\Http\JsonResponse;

class QuestionController extends Controller
{
    public function store(StoreQuestionRequest $request, Quiz $quiz, QuestionService $service): \Illuminate\Http\JsonResponse
    {
        $question = $service->create($quiz, $request->validated());

        return (new QuestionResource($question))->response()->setStatusCode(201);
    }

    public function update(UpdateQuestionRequest $request, Question $question, QuestionService $service): QuestionResource
    {
        return new QuestionResource($service->update($question, $request->validated()));
    }

    public function destroy(Question $question): JsonResponse
    {
        if ($question->quiz->attempts()->exists()) {
            abort(response()->json(['message' => 'Questions cannot be changed after a quiz has attempts.'], 409));
        }

        $this->authorize('manageQuestions', $question->quiz);
        $question->delete();

        return response()->json(['message' => 'Question deleted successfully.']);
    }
}
