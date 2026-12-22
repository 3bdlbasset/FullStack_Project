<?php

namespace App\Http\Controllers\Api\Student;

use App\Enums\AttemptStatus;
use App\Enums\QuizStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\StudentQuizDetailResource;
use App\Http\Resources\StudentQuizListResource;
use App\Models\Quiz;
use App\Models\Attempt;
use App\Services\AttemptFinalizer;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class QuizController extends Controller
{
    public function index(Request $request, AttemptFinalizer $finalizer): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'availability' => ['sometimes', Rule::in(['open', 'upcoming', 'closed', 'completed'])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $studentId = $request->user()->id;
        $finalizer->expirePastDeadlines($studentId);
        $now = now();

        $activeAttempt = fn ($query) => $query->where('student_id', $studentId)
            ->where('status', AttemptStatus::InProgress->value)->where('deadline_at', '>', $now);
        $finishedAttempt = fn ($query) => $query->where('student_id', $studentId)
            ->whereIn('status', [AttemptStatus::Submitted->value, AttemptStatus::Expired->value]);
        $completedFilter = function ($query) use ($studentId, $activeAttempt, $finishedAttempt, $now): void {
            $query->where(function ($completed) use ($studentId, $activeAttempt, $finishedAttempt, $now): void {
                $completed->where(function ($exhausted) use ($studentId, $activeAttempt): void {
                    $exhausted->whereRaw('(SELECT COUNT(*) FROM attempts WHERE attempts.quiz_id = quizzes.id AND attempts.student_id = ?) >= quizzes.max_attempts', [$studentId])
                        ->whereDoesntHave('attempts', $activeAttempt);
                })->orWhere(function ($finishedOutsideWindow) use ($finishedAttempt, $activeAttempt, $now): void {
                    $finishedOutsideWindow->whereHas('attempts', $finishedAttempt)
                        ->whereDoesntHave('attempts', $activeAttempt)
                        ->where(function ($window) use ($now): void {
                            $window->where(fn ($date) => $date->whereNotNull('start_date')->where('start_date', '>', $now))
                                ->orWhere(fn ($date) => $date->whereNotNull('end_date')->where('end_date', '<', $now));
                        });
                });
            });
        };

        $query = Quiz::query()
            ->where('status', QuizStatus::Published->value)
            ->where(function ($accessible) use ($request, $activeAttempt): void {
                $accessible->visibleToStudent($request->user())->orWhereHas('attempts', $activeAttempt);
            })
            ->with(['classrooms' => fn ($classes) => $classes->whereNull('classrooms.archived_at')
                ->whereHas('students', fn ($members) => $members->where('users.id', $studentId))])
            ->when(filled($filters['search'] ?? null), fn ($query) => $query->where('title', 'like', '%'.trim($filters['search']).'%'))
            ->withCount([
                'questions',
                'attempts as attempts_used' => fn ($query) => $query->where('student_id', $studentId),
                'attempts as active_attempts' => $activeAttempt,
                'attempts as finished_attempts' => $finishedAttempt,
            ])
            ->orderBy('start_date')
            ->when(($filters['availability'] ?? null) === 'completed', $completedFilter)
            ->when(($filters['availability'] ?? null) === 'closed', function ($query) use ($now, $completedFilter): void {
                $query->whereNotNull('end_date')->where('end_date', '<', $now)->whereNot($completedFilter);
            })
            ->when(($filters['availability'] ?? null) === 'upcoming', function ($query) use ($now, $completedFilter): void {
                $query->whereNotNull('start_date')->where('start_date', '>', $now)->whereNot($completedFilter);
            })
            ->when(($filters['availability'] ?? null) === 'open', function ($query) use ($now, $completedFilter): void {
                $query->where(fn ($window) => $window->whereNull('start_date')->orWhere('start_date', '<=', $now))
                    ->where(fn ($window) => $window->whereNull('end_date')->orWhere('end_date', '>=', $now))
                    ->whereNot($completedFilter);
            });
        $quizzes = $query->paginate(15);

        $activeAttempts = Attempt::query()
            ->where('student_id', $studentId)
            ->whereIn('quiz_id', $quizzes->getCollection()->pluck('id'))
            ->where('status', AttemptStatus::InProgress->value)
            ->where('deadline_at', '>', $now)
            ->orderByDesc('id')
            ->get(['id', 'quiz_id'])
            ->unique('quiz_id')
            ->keyBy('quiz_id');
        $lastAttempts = Attempt::query()->where('student_id', $studentId)
            ->whereIn('quiz_id', $quizzes->getCollection()->pluck('id'))
            ->whereIn('status', [AttemptStatus::Submitted->value, AttemptStatus::Expired->value])
            ->orderByDesc('submitted_at')->orderByDesc('id')->get(['id', 'quiz_id'])->unique('quiz_id')->keyBy('quiz_id');

        foreach ($quizzes as $quiz) {
            $availability = $quiz->start_date && $quiz->start_date->gt($now)
                ? 'upcoming'
                : ($quiz->end_date && $quiz->end_date->lt($now) ? 'closed' : 'open');
            $quiz->setAttribute('availability', $availability);
            $quiz->setAttribute('question_count', (int) $quiz->questions_count);
            $quiz->setAttribute('active_attempt_id', $activeAttempts->get($quiz->id)?->id);
            $quiz->setAttribute('last_attempt_id', $lastAttempts->get($quiz->id)?->id);
            $quiz->setAttribute('attempts_used', (int) $quiz->attempts_used);
            $quiz->setAttribute('attempts_remaining', max(0, $quiz->max_attempts - $quiz->attempts_used));
            $quiz->setAttribute('completed', ! $quiz->active_attempts && (
                $quiz->attempts_remaining <= 0 || ($quiz->finished_attempts > 0 && $availability !== 'open')
            ));
            $quiz->setAttribute('can_start', $availability === 'open'
                && ($quiz->active_attempts > 0 || $quiz->attempts_used < $quiz->max_attempts));
            $quiz->setAttribute('classes', $quiz->classrooms->map(fn ($classroom) => ['id' => $classroom->id, 'name' => $classroom->name])->values());
        }

        return StudentQuizListResource::collection($quizzes);
    }

    public function show(Quiz $quiz): StudentQuizDetailResource
    {
        abort_unless($quiz->status === QuizStatus::Published, 404);
        $student = request()->user();
        $isVisible = Quiz::query()->visibleToStudent($student)->whereKey($quiz->id)->exists();
        $hasActiveAttempt = $quiz->attempts()->where('student_id', $student->id)
            ->where('status', AttemptStatus::InProgress->value)->where('deadline_at', '>', now())->exists();
        abort_unless($isVisible || $hasActiveAttempt, 404);

        return new StudentQuizDetailResource($quiz->loadCount('questions')->load(['classrooms' => fn ($classes) => $classes
            ->whereNull('classrooms.archived_at')->whereHas('students', fn ($members) => $members->where('users.id', $student->id))]));
    }
}
