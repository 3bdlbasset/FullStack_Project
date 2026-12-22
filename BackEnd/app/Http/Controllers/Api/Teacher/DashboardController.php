<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Enums\AttemptStatus;
use App\Enums\QuizStatus;
use App\Http\Controllers\Controller;
use App\Models\Quiz;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $teacherId = request()->user()->id;
        $now = now();
        $quizCounts = DB::table('quizzes')->where('teacher_id', $teacherId)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as published', [QuizStatus::Published->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as draft', [QuizStatus::Draft->value])
            ->first();

        $points = DB::table('questions')->select('quiz_id')->selectRaw('SUM(points) as total_points')->groupBy('quiz_id');
        $finished = DB::table('attempts')
            ->join('quizzes', 'quizzes.id', '=', 'attempts.quiz_id')
            ->leftJoinSub($points, 'quiz_points', 'quiz_points.quiz_id', '=', 'quizzes.id')
            ->where('quizzes.teacher_id', $teacherId)
            ->whereIn('attempts.status', [AttemptStatus::Submitted->value, AttemptStatus::Expired->value]);
        $percentage = 'CASE WHEN COALESCE(quiz_points.total_points, 0) > 0 THEN attempts.score * 100.0 / quiz_points.total_points ELSE 0 END';
        $aggregates = (clone $finished)
            ->selectRaw('COUNT(*) as finished_attempts')
            ->selectRaw("AVG({$percentage}) as average_percentage")
            ->first();
        $activity = DB::table('attempts')->join('quizzes', 'quizzes.id', '=', 'attempts.quiz_id')
            ->where('quizzes.teacher_id', $teacherId)
            ->selectRaw('COUNT(DISTINCT attempts.student_id) as distinct_students')
            ->selectRaw('SUM(CASE WHEN attempts.started_at >= ? THEN 1 ELSE 0 END) as attempts_last_7_days', [$now->copy()->subDays(7)])
            ->first();

        $from = $now->copy()->startOfWeek()->subWeeks(7);
        $weekExpression = DB::getDriverName() === 'mysql'
            ? 'DATE_SUB(DATE(attempts.submitted_at), INTERVAL WEEKDAY(attempts.submitted_at) DAY)'
            : "date(attempts.submitted_at, 'weekday 0', '-6 days')";
        $groupedTrend = (clone $finished)
            ->whereBetween('attempts.submitted_at', [$from, $now])
            ->selectRaw("{$weekExpression} as week_start")
            ->selectRaw("COUNT(*) as attempts_count, AVG({$percentage}) as average_percentage")
            ->groupBy('week_start')->get()->keyBy(fn ($row) => Carbon::parse($row->week_start)->toDateString());
        $weeklyTrend = collect(range(0, 7))->map(function (int $offset) use ($from, $groupedTrend): array {
            $week = $from->copy()->addWeeks($offset);
            $row = $groupedTrend->get($week->toDateString());

            return [
                'week_start' => $week->toDateString(),
                'attempts_count' => (int) ($row->attempts_count ?? 0),
                'average_percentage' => $row?->average_percentage === null ? 0.0 : round((float) $row->average_percentage, 2),
            ];
        });

        $recentAttempts = DB::table('attempts')
            ->join('quizzes', 'quizzes.id', '=', 'attempts.quiz_id')
            ->join('users as students', 'students.id', '=', 'attempts.student_id')
            ->leftJoinSub($points, 'quiz_points', 'quiz_points.quiz_id', '=', 'quizzes.id')
            ->where('quizzes.teacher_id', $teacherId)
            ->whereIn('attempts.status', [AttemptStatus::Submitted->value, AttemptStatus::Expired->value])
            ->orderByDesc('attempts.submitted_at')->orderByDesc('attempts.id')->limit(8)
            ->get([
                'attempts.id', 'attempts.status', 'attempts.score', 'attempts.submitted_at',
                'students.id as student_id', 'students.name as student_name',
                'quizzes.id as quiz_id', 'quizzes.title as quiz_title', 'quiz_points.total_points',
            ])->map(fn ($row): array => [
                'id' => (int) $row->id,
                'student' => ['id' => (int) $row->student_id, 'name' => $row->student_name],
                'quiz' => ['id' => (int) $row->quiz_id, 'title' => $row->quiz_title],
                'percentage' => (float) $row->total_points > 0 ? round(((float) $row->score / (float) $row->total_points) * 100, 2) : 0.0,
                'status' => $row->status,
                'date' => $row->submitted_at,
            ]);

        $drafts = Quiz::query()->where('teacher_id', $teacherId)->where('status', QuizStatus::Draft->value)
            ->whereDoesntHave('questions')->orderByDesc('updated_at')->limit(8)
            ->get(['id', 'title', 'updated_at']);
        $closingSoon = Quiz::query()->where('teacher_id', $teacherId)->where('status', QuizStatus::Published->value)
            ->whereBetween('end_date', [$now, $now->copy()->addDays(7)])->orderBy('end_date')->limit(8)
            ->get(['id', 'title', 'end_date']);

        return response()->json(['data' => [
            'quizzes' => [
                'total' => (int) $quizCounts->total,
                'published' => (int) $quizCounts->published,
                'draft' => (int) $quizCounts->draft,
            ],
            'finished_attempts' => (int) $aggregates->finished_attempts,
            'attempts_last_7_days' => (int) $activity->attempts_last_7_days,
            'distinct_students' => (int) $activity->distinct_students,
            'average_percentage' => $aggregates->average_percentage === null ? null : round((float) $aggregates->average_percentage, 2),
            'weekly_trend' => $weeklyTrend,
            'recent_attempts' => $recentAttempts,
            'needs_attention' => [
                'drafts_without_questions' => $drafts,
                'closing_within_7_days' => $closingSoon,
            ],
        ]]);
    }
}
