<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Enums\AttemptStatus;
use App\Http\Controllers\Controller;
use App\Models\Quiz;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ResultsOverviewController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $filters = request()->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sort' => ['sometimes', Rule::in(['title', 'attempts_count', 'average_percentage', 'pass_rate', 'last_attempt_at', 'updated_at'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $threshold = (float) config('attempts.pass_percentage', 50);
        $points = DB::table('questions')->select('quiz_id')->selectRaw('SUM(points) as total_points')->groupBy('quiz_id');
        $attemptStats = DB::table('attempts')
            ->leftJoinSub($points, 'quiz_points', 'quiz_points.quiz_id', '=', 'attempts.quiz_id')
            ->select('attempts.quiz_id')
            ->selectRaw('COUNT(*) as attempts_count')
            ->selectRaw('MAX(attempts.submitted_at) as last_attempt_at')
            ->selectRaw("AVG(CASE WHEN attempts.status IN (?, ?) THEN CASE WHEN COALESCE(quiz_points.total_points, 0) > 0 THEN attempts.score * 100.0 / quiz_points.total_points ELSE 0 END ELSE NULL END) as average_percentage", [AttemptStatus::Submitted->value, AttemptStatus::Expired->value])
            ->selectRaw("100.0 * SUM(CASE WHEN attempts.status IN (?, ?) AND COALESCE(quiz_points.total_points, 0) > 0 AND attempts.score >= quiz_points.total_points * ? THEN 1 ELSE 0 END) / NULLIF(SUM(CASE WHEN attempts.status IN (?, ?) THEN 1 ELSE 0 END), 0) as pass_rate", [AttemptStatus::Submitted->value, AttemptStatus::Expired->value, $threshold / 100, AttemptStatus::Submitted->value, AttemptStatus::Expired->value])
            ->groupBy('attempts.quiz_id');

        $sort = $filters['sort'] ?? 'updated_at';
        $direction = $filters['direction'] ?? 'desc';
        $rows = Quiz::query()->leftJoinSub($attemptStats, 'attempt_stats', 'attempt_stats.quiz_id', '=', 'quizzes.id')
            ->where('quizzes.teacher_id', request()->user()->id)
            ->when(filled($filters['search'] ?? null), fn ($query) => $query->where('quizzes.title', 'like', '%'.trim($filters['search']).'%'))
            ->select([
                'quizzes.id', 'quizzes.title', 'quizzes.status', 'quizzes.updated_at',
                DB::raw('COALESCE(attempt_stats.attempts_count, 0) as attempts_count'),
                'attempt_stats.average_percentage', 'attempt_stats.pass_rate', 'attempt_stats.last_attempt_at',
            ])
            ->orderBy($sort === 'attempts_count' ? 'attempt_stats.attempts_count' : ($sort === 'average_percentage' || $sort === 'pass_rate' || $sort === 'last_attempt_at' ? "attempt_stats.{$sort}" : "quizzes.{$sort}"), $direction)
            ->orderBy('quizzes.id')->paginate(15);

        return response()->json([
            'data' => $rows->getCollection()->map(fn ($row): array => [
                'id' => (int) $row->id,
                'title' => $row->title,
                'status' => $row->status->value,
                'attempts_count' => (int) $row->attempts_count,
                'average_percentage' => $row->average_percentage === null ? null : round((float) $row->average_percentage, 2),
                'pass_rate' => $row->pass_rate === null ? null : round((float) $row->pass_rate, 2),
                'last_attempt_at' => $row->last_attempt_at,
            ])->values(),
            'links' => [
                'first' => $rows->url(1), 'last' => $rows->url($rows->lastPage()),
                'prev' => $rows->previousPageUrl(), 'next' => $rows->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(), 'total' => $rows->total(),
            ],
        ]);
    }
}
