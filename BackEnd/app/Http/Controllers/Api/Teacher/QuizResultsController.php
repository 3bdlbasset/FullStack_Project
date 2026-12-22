<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Enums\AttemptStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\TeacherQuizAttemptResource;
use App\Http\Resources\TeacherQuizAttemptReviewResource;
use App\Models\Attempt;
use App\Models\Quiz;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class QuizResultsController extends Controller
{
    public function index(Quiz $quiz): AnonymousResourceCollection
    {
        $this->authorize('view', $quiz);
        $filters = request()->validate([
            'status' => ['sometimes', 'nullable', Rule::in(array_column(AttemptStatus::cases(), 'value'))],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);
        $totalPoints = (float) $quiz->questions()->sum('points');
        $attempts = $quiz->attempts()
            ->with('student')
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when(filled($filters['search'] ?? null), function ($query) use ($filters): void {
                $search = trim($filters['search']);
                $query->whereHas('student', fn ($student) => $student->where(function ($fields) use ($search): void {
                    $fields->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                }));
            })
            ->orderByRaw('CASE WHEN submitted_at IS NULL THEN 1 ELSE 0 END ASC')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(15);

        $attempts->getCollection()->each(fn (Attempt $attempt) => $attempt->setAttribute('total_points_value', $totalPoints));

        return TeacherQuizAttemptResource::collection($attempts);
    }

    public function show(Quiz $quiz, int $attempt): TeacherQuizAttemptReviewResource
    {
        $this->authorize('view', $quiz);
        $record = $quiz->attempts()->whereKey($attempt)
            ->with(['student', 'quiz.questions.options', 'studentAnswers.option'])
            ->firstOrFail();
        $record->setAttribute('total_points_value', (float) $quiz->questions()->sum('points'));

        return new TeacherQuizAttemptReviewResource($record);
    }

    public function stats(Quiz $quiz): JsonResponse
    {
        $this->authorize('view', $quiz);
        $totalPoints = (float) $quiz->questions()->sum('points');
        $counts = DB::table('attempts')->where('quiz_id', $quiz->id)
            ->selectRaw('COUNT(*) as total_attempts')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as submitted_count', [AttemptStatus::Submitted->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as expired_count', [AttemptStatus::Expired->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as in_progress_count', [AttemptStatus::InProgress->value])
            ->selectRaw('COUNT(DISTINCT student_id) as distinct_students')
            ->first();

        $finished = DB::table('attempts')->where('quiz_id', $quiz->id)
            ->whereIn('status', [AttemptStatus::Submitted->value, AttemptStatus::Expired->value]);
        $threshold = (float) config('attempts.pass_percentage', 50);
        $scores = (clone $finished)
            ->selectRaw('AVG(score) as average_score, MIN(score) as min_score, MAX(score) as max_score')
            ->selectRaw('AVG(CASE WHEN ? > 0 THEN (score * 100.0 / ?) ELSE 0 END) as average_percentage', [$totalPoints, $totalPoints])
            ->selectRaw('SUM(CASE WHEN ? > 0 AND (score * 100.0 / ?) >= CAST(? AS DECIMAL(8,2)) THEN 1 ELSE 0 END) as pass_count', [$totalPoints, $totalPoints, $threshold])
            ->first();

        $percentageQuery = (clone $finished)->selectRaw(
            'CASE WHEN ? > 0 THEN (score * 100.0 / ?) ELSE 0 END as percentage',
            [$totalPoints, $totalPoints],
        );
        $bucketCounts = DB::query()->fromSub($percentageQuery, 'finished_attempts')
            ->selectRaw('CASE WHEN percentage < 20 THEN 0 WHEN percentage < 40 THEN 1 WHEN percentage < 60 THEN 2 WHEN percentage < 80 THEN 3 ELSE 4 END as bucket, COUNT(*) as bucket_count')
            ->groupBy('bucket')->pluck('bucket_count', 'bucket');

        $aggregateRows = DB::table('questions')
            ->leftJoin('options', 'options.question_id', '=', 'questions.id')
            ->leftJoin('attempts', function ($join): void {
                $join->on('attempts.quiz_id', '=', 'questions.quiz_id')
                    ->whereIn('attempts.status', [AttemptStatus::Submitted->value, AttemptStatus::Expired->value]);
            })
            ->leftJoin('student_answers', function ($join): void {
                $join->on('student_answers.attempt_id', '=', 'attempts.id')
                    ->on('student_answers.question_id', '=', 'questions.id')
                    ->on('student_answers.option_id', '=', 'options.id');
            })
            ->where('questions.quiz_id', $quiz->id)
            ->select('questions.id as question_id', 'questions.question_text', 'questions.points', 'options.id as option_id', 'options.option_text', 'options.is_correct')
            ->selectRaw('COUNT(DISTINCT CASE WHEN student_answers.option_id IS NOT NULL THEN attempts.id END) as answered_count')
            ->selectRaw('COUNT(DISTINCT CASE WHEN options.is_correct = 1 AND student_answers.option_id IS NOT NULL THEN attempts.id END) as correct_count')
            ->selectRaw('COUNT(DISTINCT student_answers.attempt_id) as selection_count')
            ->groupBy('questions.id', 'questions.question_text', 'questions.points', 'options.id', 'options.option_text', 'options.is_correct')
            ->get()
            ->groupBy('question_id');

        $questions = $quiz->questions()->with('options')->orderBy('id')->get()->map(function ($question) use ($aggregateRows): array {
            $rows = $aggregateRows->get($question->id, collect());
            $answered = (int) $rows->sum('answered_count');
            $correct = (int) $rows->sum('correct_count');
            return [
                'id' => $question->id,
                'question_text' => $question->question_text,
                'answered_count' => $answered,
                'correct_count' => $correct,
                'success_rate' => $answered > 0 ? round(($correct / $answered) * 100, 2) : null,
                'options' => $question->options->map(fn ($option): array => [
                    'id' => $option->id,
                    'option_text' => $option->option_text,
                    'selection_count' => (int) ($rows->firstWhere('option_id', $option->id)?->selection_count ?? 0),
                ])->values(),
            ];
        })->values();

        $labels = ['0-20', '20-40', '40-60', '60-80', '80-100'];
        $distribution = collect($labels)->map(fn (string $range, int $bucket): array => [
            'range' => $range,
            'count' => (int) ($bucketCounts->get($bucket, 0)),
        ]);

        return response()->json(['data' => [
            'total_points' => $totalPoints,
            'counts' => [
                'total_attempts' => (int) $counts->total_attempts,
                'submitted' => (int) $counts->submitted_count,
                'expired' => (int) $counts->expired_count,
                'in_progress' => (int) $counts->in_progress_count,
                'distinct_students' => (int) $counts->distinct_students,
            ],
            'scores' => [
                'average' => $scores->average_score === null ? null : round((float) $scores->average_score, 2),
                'min' => $scores->min_score === null ? null : (float) $scores->min_score,
                'max' => $scores->max_score === null ? null : (float) $scores->max_score,
                'average_percentage' => $scores->average_percentage === null ? null : round((float) $scores->average_percentage, 2),
                'pass_count' => (int) ($scores->pass_count ?? 0),
                'pass_percentage_threshold' => $threshold,
            ],
            'score_distribution' => $distribution,
            'questions' => $questions,
        ]]);
    }

    public function export(Quiz $quiz): mixed
    {
        $this->authorize('view', $quiz);
        $totalPoints = (float) $quiz->questions()->sum('points');

        return response()->streamDownload(function () use ($quiz, $totalPoints): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['student_name', 'student_email', 'score', 'total_points', 'percentage', 'status', 'submitted_at']);
            $quiz->attempts()->with('student')->orderBy('id')->chunkById(500, function ($attempts) use ($output, $totalPoints): void {
                foreach ($attempts as $attempt) {
                    $score = $attempt->score === null ? null : (float) $attempt->score;
                    $percentage = $score === null ? null : ($totalPoints > 0 ? round(($score / $totalPoints) * 100, 2) : 0.0);
                    $cells = [
                        $attempt->student->name,
                        $attempt->student->email,
                        $score,
                        $totalPoints,
                        $percentage,
                        $attempt->status->value,
                        $attempt->submitted_at?->toISOString(),
                    ];
                    fputcsv($output, array_map($this->spreadsheetSafe(...), $cells));
                }
            });
            fclose($output);
        }, "quiz-{$quiz->id}-attempts.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function spreadsheetSafe(mixed $value): mixed
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return $value;
        }
        $cell = (string) $value;
        return preg_match('/^[=+\-@]/', $cell) === 1 ? "'{$cell}" : $cell;
    }
}
