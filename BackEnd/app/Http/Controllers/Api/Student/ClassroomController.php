<?php

namespace App\Http\Controllers\Api\Student;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use Illuminate\Http\JsonResponse;

class ClassroomController extends Controller
{
    public function index(): JsonResponse
    {
        $student = request()->user();
        $classes = $student->classrooms()->whereNull('classrooms.archived_at')
            ->with('teacher:id,name')->withCount([
                'students',
                'quizzes as assigned_open_quizzes_count' => fn ($query) => $query
                    ->where('status', 'published')
                    ->where(fn ($window) => $window->whereNull('start_date')->orWhere('start_date', '<=', now()))
                    ->where(fn ($window) => $window->whereNull('end_date')->orWhere('end_date', '>=', now())),
            ])->orderBy('classrooms.name')->get();

        return response()->json(['data' => $classes->map(fn (Classroom $classroom) => [
            'id' => $classroom->id, 'name' => $classroom->name, 'description' => $classroom->description,
            'teacher' => ['id' => $classroom->teacher->id, 'name' => $classroom->teacher->name],
            'member_count' => (int) $classroom->students_count,
            'assigned_open_quizzes_count' => (int) $classroom->assigned_open_quizzes_count,
            'joined_at' => $classroom->pivot->joined_at,
        ])]);
    }

    public function join(): JsonResponse
    {
        $data = request()->validate(['code' => ['required', 'string', 'size:8', 'alpha_num']]);
        $classroom = Classroom::query()->where('join_code', strtoupper($data['code']))
            ->whereNull('archived_at')->first();
        if (! $classroom) {
            return response()->json(['message' => 'This class code is invalid or no longer active.'], 404);
        }

        $student = request()->user();
        if (! $classroom->students()->whereKey($student->id)->exists()) {
            $student->classrooms()->attach($classroom->id, ['joined_at' => now()]);
        }

        return response()->json(['data' => ['id' => $classroom->id, 'name' => $classroom->name, 'joined' => true]]);
    }

    public function leave(Classroom $classroom): JsonResponse
    {
        $student = request()->user();
        if (! $student->classrooms()->whereKey($classroom->id)->exists()) {
            return response()->json(['message' => 'You are not a member of this class.'], 404);
        }
        $student->classrooms()->detach($classroom->id);

        return response()->json(['message' => 'You left the class.']);
    }
}
