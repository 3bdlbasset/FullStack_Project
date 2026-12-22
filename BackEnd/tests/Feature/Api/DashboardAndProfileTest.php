<?php

namespace Tests\Feature\Api;

use App\Enums\AttemptStatus;
use App\Enums\QuizStatus;
use App\Enums\UserRole;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardAndProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_dashboards_return_zero_values_and_zero_filled_trend(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $student = User::factory()->create(['role' => UserRole::Student]);

        $this->actingAs($teacher, 'sanctum')->getJson('/api/teacher/dashboard')->assertOk()
            ->assertJsonPath('data.quizzes.total', 0)
            ->assertJsonPath('data.finished_attempts', 0)
            ->assertJsonPath('data.average_percentage', null)
            ->assertJsonCount(8, 'data.weekly_trend')
            ->assertJsonCount(0, 'data.recent_attempts');

        $this->actingAs($student, 'sanctum')->getJson('/api/student/dashboard')->assertOk()
            ->assertJsonPath('data.finished_attempts_count', 0)
            ->assertJsonPath('data.average_percentage', null)
            ->assertJsonPath('data.best_percentage', null)
            ->assertJsonPath('data.open_quizzes_count', 0)
            ->assertJsonCount(0, 'data.score_trend');
    }

    public function test_dashboard_endpoints_reject_the_wrong_role_and_unauthenticated_requests(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $student = User::factory()->create(['role' => UserRole::Student]);

        $this->getJson('/api/teacher/dashboard')->assertUnauthorized();
        $this->getJson('/api/student/dashboard')->assertUnauthorized();
        $this->actingAs($student, 'sanctum')->getJson('/api/teacher/dashboard')->assertForbidden();
        $this->actingAs($teacher, 'sanctum')->getJson('/api/student/dashboard')->assertForbidden();
    }

    public function test_teacher_dashboard_aggregates_quizzes_attempts_trend_and_attention_items(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $students = User::factory(2)->create(['role' => UserRole::Student]);
        $quiz = Quiz::factory()->create(['teacher_id' => $teacher->id, 'status' => QuizStatus::Published]);
        $question = $quiz->questions()->create(['question_text' => 'Two points', 'points' => 2]);
        $correct = $question->options()->create(['option_text' => 'Right', 'is_correct' => true]);
        $question->options()->create(['option_text' => 'Wrong', 'is_correct' => false]);
        foreach ([1, 2] as $index => $score) {
            $quiz->attempts()->create([
                'student_id' => $students[$index]->id,
                'started_at' => now()->subDays($index + 1),
                'deadline_at' => now()->subDay(),
                'submitted_at' => now()->subDays($index + 1),
                'score' => $score,
                'status' => AttemptStatus::Submitted,
            ]);
        }
        $draft = Quiz::factory()->create(['teacher_id' => $teacher->id, 'status' => QuizStatus::Draft]);
        $closing = Quiz::factory()->create([
            'teacher_id' => $teacher->id, 'status' => QuizStatus::Published, 'end_date' => now()->addDays(3),
        ]);
        $this->actingAs($teacher, 'sanctum')->getJson('/api/teacher/dashboard')->assertOk()
            ->assertJsonPath('data.quizzes.total', 3)
            ->assertJsonPath('data.quizzes.published', 2)
            ->assertJsonPath('data.quizzes.draft', 1)
            ->assertJsonPath('data.finished_attempts', 2)
            ->assertJsonPath('data.attempts_last_7_days', 2)
            ->assertJsonPath('data.distinct_students', 2)
            ->assertJsonPath('data.average_percentage', 75)
            ->assertJsonPath('data.needs_attention.drafts_without_questions.0.id', $draft->id)
            ->assertJsonPath('data.needs_attention.closing_within_7_days.0.id', $closing->id)
            ->assertJsonCount(8, 'data.weekly_trend')
            ->assertJsonPath('data.recent_attempts.0.student.id', $students[0]->id);
        $this->getJson('/api/teacher/results-overview?search='.$quiz->title)->assertOk()
            ->assertJsonPath('data.0.attempts_count', 2)
            ->assertJsonPath('data.0.average_percentage', 75)
            ->assertJsonPath('data.0.pass_rate', 100);
    }

    public function test_student_dashboard_lists_active_attempts_results_trend_and_open_quizzes(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $student = User::factory()->create(['role' => UserRole::Student]);
        $quiz = Quiz::factory()->create(['teacher_id' => $teacher->id, 'status' => QuizStatus::Published, 'end_date' => now()->addDays(4)]);
        $question = $quiz->questions()->create(['question_text' => 'Question', 'points' => 4]);
        $option = $question->options()->create(['option_text' => 'Right', 'is_correct' => true]);
        $finished = $quiz->attempts()->create([
            'student_id' => $student->id, 'started_at' => now()->subDay(), 'deadline_at' => now()->subMinutes(20),
            'submitted_at' => now()->subMinutes(10), 'score' => 3, 'status' => AttemptStatus::Submitted,
        ]);
        $quiz->attempts()->create([
            'student_id' => $student->id, 'started_at' => now()->subMinute(), 'deadline_at' => now()->addMinutes(20),
            'status' => AttemptStatus::InProgress,
        ]);
        $this->actingAs($student, 'sanctum')->getJson('/api/student/dashboard')->assertOk()
            ->assertJsonPath('data.finished_attempts_count', 1)
            ->assertJsonPath('data.average_percentage', 75)
            ->assertJsonPath('data.best_percentage', 75)
            ->assertJsonPath('data.open_quizzes_count', 1)
            ->assertJsonPath('data.in_progress_attempts.0.quiz.id', $quiz->id)
            ->assertJsonPath('data.recent_results.0.attempt_id', $finished->id)
            ->assertJsonPath('data.score_trend.0.percentage', 75)
            ->assertJsonCount(1, 'data.closing_soon');
    }

    public function test_dashboard_query_counts_do_not_grow_with_the_number_of_quizzes(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $queries = [];
        $record = false;
        DB::listen(function (QueryExecuted $event) use (&$record, &$queries): void {
            if ($record && str_starts_with(strtolower(ltrim($event->sql)), 'select')) {
                $queries[] = $event->sql;
            }
        });
        $measure = function () use (&$record, &$queries, $teacher): int {
            $queries = [];
            $record = true;
            $this->actingAs($teacher, 'sanctum')->getJson('/api/teacher/dashboard')->assertOk();
            $record = false;

            return count($queries);
        };

        Quiz::factory()->create(['teacher_id' => $teacher->id]);
        $smallCount = $measure();
        Quiz::factory(12)->create(['teacher_id' => $teacher->id]);
        $largeCount = $measure();
        $this->assertSame($smallCount, $largeCount);
    }

    public function test_student_dashboard_query_count_is_bounded_as_history_grows(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $student = User::factory()->create(['role' => UserRole::Student]);
        $queries = [];
        $record = false;
        DB::listen(function (QueryExecuted $event) use (&$record, &$queries): void {
            if ($record && str_starts_with(strtolower(ltrim($event->sql)), 'select')) {
                $queries[] = $event->sql;
            }
        });
        $measure = function () use (&$record, &$queries, $student): int {
            $queries = [];
            $record = true;
            $this->actingAs($student, 'sanctum')->getJson('/api/student/dashboard')->assertOk();
            $record = false;

            return count($queries);
        };
        $smallCount = $measure();
        foreach (range(1, 10) as $number) {
            $quiz = Quiz::factory()->create(['teacher_id' => $teacher->id, 'status' => QuizStatus::Published]);
            $quiz->questions()->create(['question_text' => "Q{$number}", 'points' => 1]);
            $quiz->attempts()->create([
                'student_id' => $student->id,
                'started_at' => now()->subDays($number),
                'deadline_at' => now()->subDays($number)->addMinutes(30),
                'submitted_at' => now()->subDays($number)->addMinutes(20),
                'score' => $number % 2,
                'status' => AttemptStatus::Submitted,
            ]);
        }
        $largeCount = $measure();

        $this->assertSame($smallCount, $largeCount);
    }

    public function test_profile_email_requires_current_password_and_password_change_revokes_other_tokens(): void
    {
        $user = User::factory()->create(['role' => UserRole::Student, 'password' => 'InitialPass123']);
        $mainToken = $user->createToken('main')->plainTextToken;
        $otherToken = $user->createToken('other')->plainTextToken;

        $this->withToken($mainToken)->patchJson('/api/me', ['email' => 'changed@example.test'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->withToken($mainToken)->patchJson('/api/me', [
            'name' => 'Updated Name', 'email' => 'changed@example.test', 'current_password' => 'InitialPass123',
        ])->assertOk()->assertJsonPath('data.name', 'Updated Name')->assertJsonPath('data.email', 'changed@example.test');
        $this->withToken($mainToken)->putJson('/api/me/password', [
            'current_password' => 'InitialPass123', 'password' => 'ChangedPass123', 'password_confirmation' => 'ChangedPass123',
        ])->assertOk();
        $this->withToken($mainToken)->getJson('/api/me')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->flushHeaders();
        app('auth')->forgetGuards();
        $this->withToken($otherToken)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_teacher_results_overview_is_scoped_searchable_sortable_and_role_protected(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $otherTeacher = User::factory()->create(['role' => UserRole::Teacher]);
        $quiz = Quiz::factory()->create(['teacher_id' => $teacher->id, 'title' => 'Algebra', 'status' => QuizStatus::Published]);
        $otherQuiz = Quiz::factory()->create(['teacher_id' => $otherTeacher->id, 'title' => 'Hidden quiz']);

        $this->actingAs($teacher, 'sanctum')->getJson('/api/teacher/results-overview?search=Algebra&sort=title')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $quiz->id)
            ->assertJsonPath('data.0.attempts_count', 0)->assertJsonPath('data.0.average_percentage', null);
        $this->getJson('/api/teacher/results-overview?search=Hidden')->assertOk()->assertJsonPath('meta.total', 0);

        $student = User::factory()->create(['role' => UserRole::Student]);
        $this->actingAs($student, 'sanctum')->getJson('/api/teacher/results-overview')->assertForbidden();
        $this->flushHeaders();
        app('auth')->forgetGuards();
        $this->getJson('/api/teacher/results-overview')->assertUnauthorized();
        $this->assertDatabaseHas('quizzes', ['id' => $otherQuiz->id]);
    }
}
