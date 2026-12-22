<?php

namespace App\Services;

use App\Enums\AttemptStatus;
use App\Enums\QuizStatus;
use App\Enums\QuizVisibility;
use App\Models\Attempt;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class StartAttempt
{
    public function __construct(private readonly AttemptFinalizer $finalizer)
    {
    }

    /** @return array{attempt: Attempt, resumed: bool} */
    public function start(User $student, Quiz $quiz): array
    {
        $result = DB::transaction(function () use ($student, $quiz): array {
            User::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            $quiz = Quiz::query()->findOrFail($quiz->id);

            if ($quiz->status !== QuizStatus::Published) {
                throw new HttpException(404, 'Quiz not found.');
            }

            $current = Attempt::query()
                ->where('student_id', $student->id)
                ->where('quiz_id', $quiz->id)
                ->where('status', AttemptStatus::InProgress->value)
                ->orderByDesc('id')
                ->first();

            if ($current && $current->deadline_at->isFuture()) {
                return [
                    'attempt' => $current->load('quiz.questions.options', 'studentAnswers'),
                    'resumed' => true,
                ];
            }

            if ($current) {
                $this->finalizer->finalize($current, AttemptStatus::Expired);
            }

            if ($quiz->start_date && $quiz->start_date->isFuture()) {
                throw new HttpException(422, 'This quiz is not open yet.');
            }

            if ($quiz->end_date && $quiz->end_date->isPast()) {
                throw new HttpException(422, 'This quiz is closed.');
            }

            if ($quiz->visibility === QuizVisibility::ClassesOnly && ! $quiz->classrooms()
                ->whereNull('classrooms.archived_at')->whereHas('students', fn ($members) => $members->where('users.id', $student->id))->exists()) {
                throw new HttpException(404, 'Quiz not found.');
            }

            $attemptsUsed = Attempt::query()
                ->where('student_id', $student->id)
                ->where('quiz_id', $quiz->id)
                ->count();

            if ($attemptsUsed >= $quiz->max_attempts) {
                return ['error' => 'No attempts left for this quiz.'];
            }

            $startedAt = now();
            $deadline = $startedAt->copy()->addMinutes($quiz->duration);
            if ($quiz->end_date && $quiz->end_date->lt($deadline)) {
                $deadline = $quiz->end_date->copy();
            }

            $attempt = $quiz->attempts()->create([
                'student_id' => $student->id,
                'started_at' => $startedAt,
                'deadline_at' => $deadline,
                'status' => AttemptStatus::InProgress,
            ]);

            return [
                'attempt' => $attempt->load('quiz.questions.options', 'studentAnswers'),
                'resumed' => false,
            ];
        });

        if (isset($result['error'])) {
            throw new HttpException(409, $result['error']);
        }

        return $result;
    }
}
