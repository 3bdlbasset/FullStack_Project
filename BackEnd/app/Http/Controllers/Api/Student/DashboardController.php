<?php

namespace App\Http\Controllers\Api\Student;

use App\Enums\AttemptStatus;
use App\Enums\QuizStatus;
use App\Http\Controllers\Controller;
use App\Models\Attempt;
use App\Models\Quiz;
use App\Services\AttemptFinalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(AttemptFinalizer $finalizer): JsonResponse
    {
        $studentId = request()->user()->id;
        $now = now();
        $finalizer->expirePastDeadlines($studentId);

        $points = DB::table('questions')->select('quiz_id')->selectRaw('SUM(points) as total_points')->groupBy('quiz_id');
        $finished = DB::table('attempts')
            ->join('quizzes', 'quizzes.id', '=', 'attempts.quiz_id')
            ->leftJoinSub($points, 'quiz_points', 'quiz_points.quiz_id', '=', 'quizzes.id')
            ->where('attempts.student_id', $studentId)
            ->whereIn('attempts.status', [AttemptStatus::Submitted->value, AttemptStatus::Expired->value]);
        $percentage = 'CASE WHEN COALESCE(quiz_points.total_points, 0) > 0 THEN attempts.score * 100.0 / quiz_points.total_points ELSE 0 END';
        $scoreStats = (clone $finished)->selectRaw("COUNT(*) as finished_count, AVG({$percentage}) as average_percentage, MAX({$percentage}) as best_percentage")->first();

        $canStillAttempt = function ($query) use ($studentId, $now): void {
            $query->where(function ($eligibility) use ($studentId, $now): void {
                $eligibility->whereHas('attempts', fn ($attempts) => $attempts
                    ->where('student_id', $studentId)
                    ->where('status', AttemptStatus::InProgress->value)
                    ->where('deadline_at', '>', $now))
                    ->orWhereRaw('(SELECT COUNT(*) FROM attempts WHERE attempts.quiz_id = quizzes.id AND attempts.student_id = ?) < quizzes.max_attempts', [$studentId]);
            });
        };
        $currentlyOpen = Quiz::query()->visibleToStudent(request()->user())->where('status', QuizStatus::Published->value)
            ->where(fn ($query) => $query->whereNull('start_date')->orWhere('start_date', '<=', $now))
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', $now));
        $openQuery = clone $currentlyOpen;
        $canStillAttempt($openQuery);
        $openQuizCount = $openQuery->count();

        $inProgress = Attempt::query()->where('student_id', $studentId)
            ->where('status', AttemptStatus::InProgress->value)->where('deadline_at', '>', $now)
            ->with(['quiz:id,title,end_date', 'quiz.classrooms' => fn ($classes) => $classes->whereNull('classrooms.archived_at')
                ->whereHas('students', fn ($members) => $members->where('users.id', $studentId))])->orderBy('deadline_at')->limit(10)->get()
            ->map(fn (Attempt $attempt): array => [
                'id' => $attempt->id,
                'quiz' => ['id' => $attempt->quiz->id, 'title' => $attempt->quiz->title],
                'classes' => $attempt->quiz->classrooms->map(fn ($classroom) => ['id' => $classroom->id, 'name' => $classroom->name])->values(),
                'deadline_at' => $attempt->deadline_at?->toISOString(),
                'remaining_seconds' => max(0, (int) $now->diffInSeconds($attempt->deadline_at, false)),
            ]);

        $closingSoon = Quiz::query()->visibleToStudent(request()->user())->where('status', QuizStatus::Published->value)
            ->where(fn ($query) => $query->whereNull('start_date')->orWhere('start_date', '<=', $now))
            ->whereBetween('end_date', [$now, $now->copy()->addDays(7)])
            ->where(function ($query) use ($canStillAttempt, $studentId, $now): void {
                $canStillAttempt($query);
            })->orderBy('end_date')->limit(8)->with(['classrooms' => fn ($classes) => $classes->whereNull('classrooms.archived_at')
                ->whereHas('students', fn ($members) => $members->where('users.id', $studentId))])->get(['id', 'title', 'end_date']);

        $recentRows = (clone $finished)
            ->orderByDesc('attempts.submitted_at')->orderByDesc('attempts.id')->limit(5)
            ->get([
                'attempts.id', 'attempts.status', 'attempts.score', 'attempts.submitted_at',
                'quizzes.id as quiz_id', 'quizzes.title as quiz_title', 'quiz_points.total_points',
            ]);
        $resultClasses = DB::table('classroom_quiz')->join('classrooms', 'classrooms.id', '=', 'classroom_quiz.classroom_id')
            ->join('classroom_student', 'classroom_student.classroom_id', '=', 'classrooms.id')
            ->where('classroom_student.student_id', $studentId)->whereNull('classrooms.archived_at')
            ->whereIn('classroom_quiz.quiz_id', $recentRows->pluck('quiz_id'))
            ->get(['classroom_quiz.quiz_id', 'classrooms.id', 'classrooms.name'])
            ->groupBy('quiz_id');
        $recentResults = $recentRows->map(fn ($row): array => [
                'attempt_id' => (int) $row->id,
                'quiz' => ['id' => (int) $row->quiz_id, 'title' => $row->quiz_title],
                'classes' => $resultClasses->get($row->quiz_id, collect())->map(fn ($classroom) => ['id' => (int) $classroom->id, 'name' => $classroom->name])->values(),
                'status' => $row->status,
                'score' => (float) $row->score,
                'total_points' => (float) ($row->total_points ?? 0),
                'percentage' => (float) ($row->total_points ?? 0) > 0 ? round(((float) $row->score / (float) $row->total_points) * 100, 2) : 0.0,
                'date' => $row->submitted_at,
            ]);
        $trend = (clone $finished)->orderByDesc('attempts.submitted_at')->orderByDesc('attempts.id')->limit(10)
            ->get(['attempts.id', 'attempts.submitted_at', DB::raw("{$percentage} as percentage")])
            ->sortBy('submitted_at')->values()
            ->map(fn ($row): array => ['attempt_id' => (int) $row->id, 'date' => $row->submitted_at, 'percentage' => round((float) $row->percentage, 2)]);

        return response()->json(['data' => [
            'finished_attempts_count' => (int) $scoreStats->finished_count,
            'average_percentage' => $scoreStats->average_percentage === null ? null : round((float) $scoreStats->average_percentage, 2),
            'best_percentage' => $scoreStats->best_percentage === null ? null : round((float) $scoreStats->best_percentage, 2),
            'open_quizzes_count' => $openQuizCount,
            'in_progress_attempts' => $inProgress,
            'closing_soon' => $closingSoon->map(fn (Quiz $quiz) => [
                'id' => $quiz->id, 'title' => $quiz->title, 'end_date' => $quiz->end_date?->toISOString(),
                'classes' => $quiz->classrooms->map(fn ($classroom) => ['id' => $classroom->id, 'name' => $classroom->name])->values(),
            ]),
            'recent_results' => $recentResults,
            'score_trend' => $trend,
        ]]);
    }
}
