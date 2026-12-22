<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Enums\AttemptStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreClassroomRequest;
use App\Http\Requests\UpdateClassroomRequest;
use App\Models\Classroom;
use App\Models\Quiz;
use App\Models\User;
use App\Services\JoinCodeGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClassroomController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorize('viewAny', Classroom::class);
        $classrooms = request()->user()->ownedClassrooms()->withCount(['students', 'quizzes'])->latest()->get();

        return response()->json(['data' => $classrooms->map(fn (Classroom $classroom) => $this->summary($classroom))]);
    }

    public function store(StoreClassroomRequest $request, JoinCodeGenerator $codes): JsonResponse
    {
        $classroom = Classroom::create([
            ...$request->validated(), 'teacher_id' => $request->user()->id,
            'join_code' => $codes->generate(),
        ])->loadCount(['students', 'quizzes']);

        return response()->json(['data' => $this->summary($classroom)], 201);
    }

    public function show(Classroom $classroom): JsonResponse
    {
        $this->authorize('view', $classroom);
        $classroom->loadCount(['students', 'quizzes']);

        return response()->json(['data' => $this->summary($classroom)]);
    }

    public function update(UpdateClassroomRequest $request, Classroom $classroom): JsonResponse
    {
        $classroom->update($request->validated());
        $classroom->refresh()->loadCount(['students', 'quizzes']);

        return response()->json(['data' => $this->summary($classroom)]);
    }

    public function archive(Classroom $classroom): JsonResponse
    {
        $this->authorize('update', $classroom);
        $classroom->update(['archived_at' => now()]);

        return response()->json(['data' => $this->summary($classroom->loadCount(['students', 'quizzes']))]);
    }

    public function unarchive(Classroom $classroom): JsonResponse
    {
        $this->authorize('update', $classroom);
        $classroom->update(['archived_at' => null]);

        return response()->json(['data' => $this->summary($classroom->loadCount(['students', 'quizzes']))]);
    }

    public function regenerateCode(Classroom $classroom, JoinCodeGenerator $codes): JsonResponse
    {
        $this->authorize('update', $classroom);
        $classroom->update(['join_code' => $codes->generate()]);

        return response()->json(['data' => ['join_code' => $classroom->join_code]]);
    }

    public function students(Classroom $classroom): JsonResponse
    {
        $this->authorize('view', $classroom);
        $points = DB::table('questions')->select('quiz_id')->selectRaw('SUM(points) as total_points')->groupBy('quiz_id');
        $stats = DB::table('attempts')->join('classroom_quiz as cq', 'cq.quiz_id', '=', 'attempts.quiz_id')
            ->leftJoinSub($points, 'qp', 'qp.quiz_id', '=', 'attempts.quiz_id')
            ->where('cq.classroom_id', $classroom->id)
            ->select('attempts.student_id')->selectRaw('COUNT(*) as attempts_count')
            ->selectRaw('AVG(CASE WHEN attempts.status IN (?, ?) AND COALESCE(qp.total_points, 0) > 0 THEN attempts.score * 100.0 / qp.total_points ELSE NULL END) as average_percentage', [AttemptStatus::Submitted->value, AttemptStatus::Expired->value])
            ->groupBy('attempts.student_id');
        $students = User::query()->join('classroom_student as cs', 'cs.student_id', '=', 'users.id')
            ->leftJoinSub($stats, 'student_stats', 'student_stats.student_id', '=', 'users.id')
            ->where('cs.classroom_id', $classroom->id)
            ->select(['users.id', 'users.name', 'users.email', 'cs.joined_at'])
            ->selectRaw('COALESCE(student_stats.attempts_count, 0) as attempts_count')
            ->addSelect('student_stats.average_percentage')->orderBy('users.name')->paginate(20);

        return response()->json($students);
    }

    public function removeStudent(Classroom $classroom, User $student): JsonResponse
    {
        $this->authorize('update', $classroom);
        $classroom->students()->detach($student->id);

        return response()->json(['message' => 'Student removed from class.']);
    }

    public function syncQuizzes(Classroom $classroom): JsonResponse
    {
        $this->authorize('update', $classroom);
        $data = request()->validate([
            'quiz_ids' => ['required', 'array'],
            'quiz_ids.*' => ['integer', 'distinct'],
        ]);
        $ids = array_values($data['quiz_ids']);
        $owned = Quiz::query()->where('teacher_id', request()->user()->id)->whereIn('id', $ids)->count();
        if ($owned !== count($ids)) {
            throw ValidationException::withMessages(['quiz_ids' => ['Choose only quizzes owned by you.']]);
        }
        $classroom->quizzes()->sync(collect($ids)->mapWithKeys(fn ($id) => [$id => ['assigned_at' => now()]]));

        return $this->assignedQuizzes($classroom);
    }

    public function assignedQuizzes(Classroom $classroom): JsonResponse
    {
        $this->authorize('view', $classroom);
        $points = DB::table('questions')->select('quiz_id')->selectRaw('SUM(points) as total_points')->groupBy('quiz_id');
        $members = DB::table('classroom_student')->select('student_id')->where('classroom_id', $classroom->id);
        $averages = DB::table('attempts')->joinSub($members, 'cm', 'cm.student_id', '=', 'attempts.student_id')
            ->leftJoinSub($points, 'qp', 'qp.quiz_id', '=', 'attempts.quiz_id')
            ->whereIn('attempts.status', [AttemptStatus::Submitted->value, AttemptStatus::Expired->value])
            ->select('attempts.quiz_id')->selectRaw('AVG(CASE WHEN COALESCE(qp.total_points, 0) > 0 THEN attempts.score * 100.0 / qp.total_points ELSE NULL END) as class_average')
            ->groupBy('attempts.quiz_id');
        $attemptCounts = DB::table('attempts')->select('quiz_id')->selectRaw('COUNT(*) as attempts_count')->groupBy('quiz_id');
        $quizzes = DB::table('classroom_quiz')->join('quizzes', 'quizzes.id', '=', 'classroom_quiz.quiz_id')
            ->leftJoinSub($averages, 'class_results', 'class_results.quiz_id', '=', 'quizzes.id')
            ->leftJoinSub($attemptCounts, 'quiz_attempt_counts', 'quiz_attempt_counts.quiz_id', '=', 'quizzes.id')
            ->where('classroom_quiz.classroom_id', $classroom->id)->orderBy('quizzes.title')
            ->get(['quizzes.id', 'quizzes.title', 'quizzes.status', 'quizzes.visibility', 'classroom_quiz.assigned_at', 'class_results.class_average', 'quiz_attempt_counts.attempts_count']);

        return response()->json(['data' => $quizzes->map(fn ($quiz) => [
            'id' => $quiz->id, 'title' => $quiz->title, 'status' => $quiz->status,
            'visibility' => $quiz->visibility, 'attempts_count' => (int) ($quiz->attempts_count ?? 0),
            'class_average' => $quiz->class_average === null ? null : round((float) $quiz->class_average, 2),
            'assigned_at' => $quiz->assigned_at,
        ])]);
    }

    private function summary(Classroom $classroom): array
    {
        return [
            'id' => $classroom->id, 'name' => $classroom->name, 'description' => $classroom->description,
            'join_code' => $classroom->join_code, 'archived_at' => $classroom->archived_at?->toISOString(),
            'students_count' => (int) ($classroom->students_count ?? 0), 'quizzes_count' => (int) ($classroom->quizzes_count ?? 0),
        ];
    }
}
