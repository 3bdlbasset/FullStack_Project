<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Enums\QuizStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreQuizRequest;
use App\Http\Requests\UpdateQuizRequest;
use App\Http\Resources\QuizResource;
use App\Models\Quiz;
use App\Services\QuizPublisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use App\Enums\QuizVisibility;

class QuizController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Quiz::class);
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', Rule::in(array_column(QuizStatus::cases(), 'value'))],
            'sort' => ['sometimes', Rule::in(['updated_at', 'title', 'attempts_count'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $sort = $filters['sort'] ?? 'updated_at';
        $direction = $filters['direction'] ?? 'desc';

        return QuizResource::collection(
            request()->user()->createdQuizzes()->with(['classrooms:id,name'])->withCount(['questions', 'attempts'])
                ->when(filled($filters['search'] ?? null), fn ($query) => $query->where('title', 'like', '%'.trim($filters['search']).'%'))
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->orderBy($sort, $direction)->orderBy('id')->paginate($filters['per_page'] ?? 15)
        );
    }

    public function store(StoreQuizRequest $request): JsonResponse
    {
        $values = $request->validated();
        $classroomIds = $values['classroom_ids'] ?? [];
        unset($values['classroom_ids']);
        $quiz = DB::transaction(function () use ($request, $values, $classroomIds): Quiz {
            $quiz = $request->user()->createdQuizzes()->create([
                ...$values,
                'max_attempts' => $request->validated('max_attempts', 1),
                'show_corrections' => $request->validated('show_corrections', true),
                'visibility' => $request->validated('visibility', QuizVisibility::AllStudents->value),
                'status' => QuizStatus::Draft,
            ]);
            $quiz->classrooms()->syncWithPivotValues($classroomIds, ['assigned_at' => now()]);

            return $quiz;
        });

        $quiz->load(['classrooms:id,name'])->loadCount(['questions', 'attempts']);
        return (new QuizResource($quiz))->response()->setStatusCode(201);
    }

    public function show(Quiz $quiz): QuizResource
    {
        $this->authorize('view', $quiz);

        return new QuizResource($quiz->load('questions.options', 'classrooms:id,name')->loadCount(['questions', 'attempts']));
    }

    public function update(UpdateQuizRequest $request, Quiz $quiz): QuizResource
    {
        $values = $request->validated();
        $classroomIds = $values['classroom_ids'] ?? null;
        unset($values['classroom_ids']);
        DB::transaction(function () use ($quiz, $values, $classroomIds): void {
            $quiz->update($values);
            if ($classroomIds !== null) {
                $quiz->classrooms()->syncWithPivotValues($classroomIds, ['assigned_at' => now()]);
            }
        });

        return new QuizResource($quiz->refresh()->load(['classrooms:id,name'])->loadCount(['questions', 'attempts']));
    }

    public function destroy(Quiz $quiz): JsonResponse
    {
        $this->authorize('view', $quiz);
        if ($quiz->attempts()->exists()) {
            return response()->json([
                'message' => 'A quiz with attempts cannot be deleted.',
            ], 409);
        }

        $quiz->delete();

        return response()->json(['message' => 'Quiz deleted successfully.']);
    }

    public function publish(Quiz $quiz, QuizPublisher $publisher): JsonResponse|QuizResource
    {
        $this->authorize('update', $quiz);
        $problems = $publisher->publish($quiz);

        if ($problems !== []) {
            return response()->json([
                'message' => 'The quiz cannot be published.',
                'problems' => $problems,
            ], 422);
        }

        return new QuizResource($quiz->refresh()->load('questions.options', 'classrooms:id,name')->loadCount(['questions', 'attempts']));
    }

    public function unpublish(Quiz $quiz, QuizPublisher $publisher): JsonResponse|QuizResource
    {
        $this->authorize('update', $quiz);
        if ($quiz->attempts()->where('status', 'in_progress')->exists()) {
            return response()->json([
                'message' => 'A quiz with in-progress attempts cannot be unpublished.',
            ], 409);
        }

        $publisher->unpublish($quiz);

        return new QuizResource($quiz->refresh()->load('classrooms:id,name')->loadCount(['questions', 'attempts']));
    }
}
