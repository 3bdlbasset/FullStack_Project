<?php

namespace Tests\Feature\Api;

use App\Enums\AttemptStatus;
use App\Enums\QuizStatus;
use App\Enums\QuizVisibility;
use App\Enums\UserRole;
use App\Models\Classroom;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ClassroomsTest extends TestCase
{
    use RefreshDatabase;

    private function teacher(): User
    {
        return User::factory()->create(['role' => UserRole::Teacher]);
    }

    private function student(): User
    {
        return User::factory()->create(['role' => UserRole::Student]);
    }

    private function classroom(User $teacher, array $attributes = []): Classroom
    {
        return Classroom::create(array_merge([
            'teacher_id' => $teacher->id,
            'name' => 'Biology 101',
            'join_code' => strtoupper(fake()->unique()->bothify('########')),
        ], $attributes));
    }

    private function quiz(User $teacher, array $attributes = []): Quiz
    {
        return Quiz::factory()->create(array_merge([
            'teacher_id' => $teacher->id,
            'status' => QuizStatus::Published,
            'visibility' => QuizVisibility::AllStudents,
        ], $attributes));
    }

    public function test_visibility_matrix_and_start_attempt_enforce_class_membership(): void
    {
        $teacher = $this->teacher();
        $member = $this->student();
        $outsider = $this->student();
        $class = $this->classroom($teacher);
        $class->students()->attach($member->id, ['joined_at' => now()]);
        $assigned = $this->quiz($teacher, ['visibility' => QuizVisibility::ClassesOnly]);
        $assigned->classrooms()->attach($class->id, ['assigned_at' => now()]);
        $global = $this->quiz($teacher);

        $this->actingAs($member, 'sanctum')->getJson('/api/student/quizzes')->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.classes.0.name', 'Biology 101');
        $this->getJson('/api/student/dashboard')->assertOk()->assertJsonPath('data.open_quizzes_count', 2);
        $this->getJson("/api/student/quizzes/{$assigned->id}")->assertOk();
        $this->postJson("/api/student/quizzes/{$assigned->id}/attempts")->assertCreated();
        $this->actingAs($outsider, 'sanctum')->getJson('/api/student/quizzes')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $global->id);
        $this->getJson("/api/student/quizzes/{$assigned->id}")->assertNotFound();
        $this->postJson("/api/student/quizzes/{$assigned->id}/attempts")->assertNotFound();

        $archived = $this->classroom($teacher, ['name' => 'Archived class', 'archived_at' => now()]);
        $archived->students()->attach($outsider->id, ['joined_at' => now()]);
        $archivedQuiz = $this->quiz($teacher, ['visibility' => QuizVisibility::ClassesOnly]);
        $archivedQuiz->classrooms()->attach($archived->id, ['assigned_at' => now()]);
        $this->getJson('/api/student/quizzes')->assertJsonPath('meta.total', 1);
        $this->postJson("/api/student/quizzes/{$archivedQuiz->id}/attempts")->assertNotFound();
    }

    public function test_removed_member_can_resume_existing_attempt_but_cannot_start_another(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $class = $this->classroom($teacher);
        $class->students()->attach($student->id, ['joined_at' => now()]);
        $quiz = $this->quiz($teacher, ['visibility' => QuizVisibility::ClassesOnly, 'max_attempts' => 2]);
        $quiz->classrooms()->attach($class->id, ['assigned_at' => now()]);
        $this->actingAs($student, 'sanctum');
        $attemptId = $this->postJson("/api/student/quizzes/{$quiz->id}/attempts")->assertCreated()->json('data.id');
        $class->students()->detach($student->id);

        $this->getJson('/api/student/quizzes')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.active_attempt_id', $attemptId);
        $this->getJson("/api/student/quizzes/{$quiz->id}")->assertOk();
        $this->postJson("/api/student/quizzes/{$quiz->id}/attempts")->assertOk()->assertJsonPath('data.id', $attemptId);
        $this->getJson("/api/student/attempts/{$attemptId}")->assertOk();
        $this->postJson("/api/student/quizzes/{$quiz->id}/attempts")->assertOk();
        $this->postJson("/api/student/attempts/{$attemptId}/submit")->assertOk();
        $this->getJson("/api/student/attempts/{$attemptId}/result")->assertOk();
        $this->postJson("/api/student/quizzes/{$quiz->id}/attempts")->assertNotFound();
    }

    public function test_join_is_idempotent_rejects_archived_and_rotated_codes_and_is_throttled(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $class = $this->classroom($teacher, ['join_code' => 'ABCD2345']);
        $this->actingAs($student, 'sanctum')->postJson('/api/student/classes/join', ['code' => 'abcd2345'])
            ->assertOk()->assertJsonPath('data.id', $class->id);
        $joinedAt = DB::table('classroom_student')->where('classroom_id', $class->id)->value('joined_at');
        $this->postJson('/api/student/classes/join', ['code' => $class->join_code])->assertOk();
        $this->assertSame($joinedAt, DB::table('classroom_student')->where('classroom_id', $class->id)->value('joined_at'));
        $this->getJson('/api/student/classes')->assertOk()->assertJsonPath('data.0.teacher.name', $teacher->name)
            ->assertJsonPath('data.0.member_count', 1);

        $oldCode = $class->join_code;
        $newCode = $this->actingAs($teacher, 'sanctum')->postJson("/api/classrooms/{$class->id}/regenerate-code")
            ->assertOk()->json('data.join_code');
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $newCode);
        $this->assertNotSame($oldCode, $newCode);
        $this->actingAs($student, 'sanctum')->postJson('/api/student/classes/join', ['code' => $oldCode])->assertNotFound();
        $this->postJson('/api/student/classes/join', ['code' => 'ZZZZZZZZ'])->assertNotFound()
            ->assertJsonPath('message', 'This class code is invalid or no longer active.');
        $class->update(['archived_at' => now()]);
        $this->postJson('/api/student/classes/join', ['code' => $newCode])->assertNotFound()
            ->assertJsonPath('message', 'This class code is invalid or no longer active.');
        $this->deleteJson("/api/student/classes/{$class->id}")->assertOk();
    }

    public function test_teacher_class_ownership_and_quiz_assignment_are_enforced(): void
    {
        $owner = $this->teacher();
        $otherTeacher = $this->teacher();
        $class = $this->classroom($owner);
        $foreignClass = $this->classroom($otherTeacher, ['name' => 'Other class']);
        $ownQuiz = $this->quiz($owner);
        $foreignQuiz = $this->quiz($otherTeacher);
        $this->actingAs($owner, 'sanctum');
        $this->getJson("/api/classrooms/{$foreignClass->id}")->assertForbidden();
        $this->putJson("/api/classrooms/{$class->id}/quizzes", ['quiz_ids' => [$foreignQuiz->id]])->assertUnprocessable();
        $this->putJson("/api/classrooms/{$class->id}/quizzes", ['quiz_ids' => [$ownQuiz->id]])->assertOk()
            ->assertJsonPath('data.0.id', $ownQuiz->id)->assertJsonPath('data.0.attempts_count', 0)
            ->assertJsonPath('data.0.class_average', null);
        $this->assertDatabaseHas('classroom_quiz', ['classroom_id' => $class->id, 'quiz_id' => $ownQuiz->id]);
        $student = $this->student();
        $this->actingAs($student, 'sanctum')->getJson('/api/classrooms')->assertForbidden();
    }

    public function test_class_student_stats_and_removal_preserve_attempt_history(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $class = $this->classroom($teacher);
        $class->students()->attach($student->id, ['joined_at' => now()]);
        $quiz = $this->quiz($teacher);
        $quiz->classrooms()->attach($class->id, ['assigned_at' => now()]);
        $quiz->questions()->create(['question_text' => 'Q', 'points' => 4])->options()->create(['option_text' => 'A', 'is_correct' => true]);
        $quiz->attempts()->create(['student_id' => $student->id, 'started_at' => now()->subDay(), 'deadline_at' => now()->subHours(23), 'submitted_at' => now()->subHours(23), 'score' => 3, 'status' => AttemptStatus::Submitted]);
        $this->actingAs($teacher, 'sanctum')->getJson("/api/classrooms/{$class->id}/students")->assertOk()
            ->assertJsonPath('data.0.attempts_count', 1)->assertJsonPath('data.0.average_percentage', 75);
        $classQuizzes = $this->getJson("/api/classrooms/{$class->id}/quizzes")->assertOk();
        $this->assertEquals(75, $classQuizzes->json('data.0.class_average'), json_encode($classQuizzes->json()));
        $this->deleteJson("/api/classrooms/{$class->id}/students/{$student->id}")->assertOk();
        $this->assertDatabaseHas('attempts', ['student_id' => $student->id, 'quiz_id' => $quiz->id]);
        $this->assertDatabaseMissing('classroom_student', ['classroom_id' => $class->id, 'student_id' => $student->id]);
    }

    public function test_teacher_can_create_and_update_owned_class_and_quiz_visibility(): void
    {
        $teacher = $this->teacher();
        $this->actingAs($teacher, 'sanctum');
        $class = $this->postJson('/api/classrooms', ['name' => 'Physics', 'description' => 'Grade 9'])
            ->assertCreated()->assertJsonPath('data.name', 'Physics')->json('data');
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $class['join_code']);
        $this->patchJson("/api/classrooms/{$class['id']}", ['name' => 'Physics II'])
            ->assertOk()->assertJsonPath('data.name', 'Physics II');

        $quiz = $this->postJson('/api/quizzes', [
            'title' => 'Restricted test', 'duration' => 20, 'visibility' => 'classes_only', 'classroom_ids' => [$class['id']],
        ])->assertCreated()->assertJsonPath('data.visibility', 'classes_only')
            ->assertJsonPath('data.classroom_ids.0', $class['id'])->json('data');
        $this->patchJson("/api/quizzes/{$quiz['id']}", ['visibility' => 'all_students', 'classroom_ids' => []])
            ->assertOk()->assertJsonPath('data.visibility', 'all_students')->assertJsonPath('data.classroom_ids', []);
    }

    public function test_class_and_quiz_pivot_foreign_keys_cascade_without_deleting_history(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $class = $this->classroom($teacher);
        $class->students()->attach($student->id, ['joined_at' => now()]);
        $quiz = $this->quiz($teacher);
        $class->quizzes()->attach($quiz->id, ['assigned_at' => now()]);
        $class->delete();
        $this->assertDatabaseMissing('classroom_student', ['classroom_id' => $class->id]);
        $this->assertDatabaseMissing('classroom_quiz', ['classroom_id' => $class->id]);
        $this->assertDatabaseHas('quizzes', ['id' => $quiz->id]);
    }

    public function test_student_quiz_query_count_stays_bounded_as_class_memberships_grow(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();
        $this->actingAs($student, 'sanctum');
        $queryCount = 0;
        $record = false;
        DB::listen(function (QueryExecuted $event) use (&$record, &$queryCount): void {
            if ($record && str_starts_with(strtolower(ltrim($event->sql)), 'select')) $queryCount++;
        });
        $measure = function () use (&$record, &$queryCount): int {
            $queryCount = 0; $record = true;
            $this->getJson('/api/student/quizzes')->assertOk();
            $record = false;
            return $queryCount;
        };
        $addClassQuiz = function (int $index) use ($teacher, $student): void {
            $class = $this->classroom($teacher, ['name' => "Class {$index}"]);
            $class->students()->attach($student->id, ['joined_at' => now()]);
            $quiz = $this->quiz($teacher, ['visibility' => QuizVisibility::ClassesOnly]);
            $class->quizzes()->attach($quiz->id, ['assigned_at' => now()]);
        };
        $addClassQuiz(1);
        $baseline = $measure();
        for ($index = 2; $index <= 8; $index++) $addClassQuiz($index);
        $grown = $measure();
        $this->assertSame($baseline, $grown);
    }

    public function test_join_code_guessing_is_throttled_per_student(): void
    {
        $this->actingAs($this->student(), 'sanctum');
        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->postJson('/api/student/classes/join', ['code' => 'NOTACODE'])->assertNotFound();
        }
        $this->postJson('/api/student/classes/join', ['code' => 'NOTACODE'])->assertTooManyRequests();
    }
}
