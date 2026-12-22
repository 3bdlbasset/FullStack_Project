<?php

namespace Tests\Feature\Api;

use App\Enums\AttemptStatus;
use App\Enums\UserRole;
use App\Models\Attempt;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherQuizResultsTest extends TestCase
{
    use RefreshDatabase;

    private function teacher(): User
    {
        return User::factory()->create(['role' => UserRole::Teacher]);
    }

    private function addQuestion(Quiz $quiz, string $text = 'Question', float $points = 2): array
    {
        $question = $quiz->questions()->create(['question_text' => $text, 'points' => $points]);
        $right = $question->options()->create(['option_text' => 'Right', 'is_correct' => true]);
        $wrong = $question->options()->create(['option_text' => 'Wrong', 'is_correct' => false]);
        return [$question, $right, $wrong];
    }

    private function makeAttempt(Quiz $quiz, User $student, string $status, ?float $score): Attempt
    {
        return $quiz->attempts()->create([
            'student_id' => $student->id,
            'started_at' => now()->subMinutes(5),
            'deadline_at' => now()->subMinute(),
            'submitted_at' => $status === 'in_progress' ? null : now()->subMinute(),
            'score' => $score,
            'status' => $status,
        ]);
    }

    public function test_teacher_attempt_list_filters_and_returns_attempts_count(): void
    {
        $teacher = $this->teacher();
        $quiz = Quiz::factory()->create(['teacher_id' => $teacher->id]);
        $this->addQuestion($quiz, points: 2);
        $nora = User::factory()->create(['name' => 'Nora Student', 'email' => 'nora@example.test']);
        $sam = User::factory()->create(['name' => 'Sam Learner']);
        $attempt = $this->makeAttempt($quiz, $nora, 'submitted', 2);
        $this->makeAttempt($quiz, $sam, 'expired', 1);
        $this->makeAttempt($quiz, $nora, 'in_progress', null);
        $this->actingAs($teacher, 'sanctum');

        $this->getJson("/api/quizzes/{$quiz->id}/attempts?status=submitted&search=nora")
            ->assertOk()->assertJsonPath('data.0.id', $attempt->id)
            ->assertJsonPath('data.0.student.email', 'nora@example.test')
            ->assertJsonPath('data.0.total_points', 2)
            ->assertJsonPath('data.0.percentage', 100)
            ->assertJsonPath('data.0.duration_seconds', 240);
        $this->getJson("/api/quizzes/{$quiz->id}/attempts?search=missing")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/quizzes/{$quiz->id}/attempts")->assertOk()->assertJsonPath('data.2.status', 'in_progress')->assertJsonPath('data.2.duration_seconds', null);
        $this->getJson("/api/quizzes/{$quiz->id}")->assertOk()->assertJsonPath('data.attempts_count', 3);
    }

    public function test_review_and_stats_aggregate_finished_attempts_and_answers(): void
    {
        config(['attempts.pass_percentage' => 50]);
        $teacher = $this->teacher();
        $quiz = Quiz::factory()->create(['teacher_id' => $teacher->id]);
        [$q1, $right1, $wrong1] = $this->addQuestion($quiz, 'First', 2);
        [$q2, $right2] = $this->addQuestion($quiz, 'Second', 2);
        $studentA = User::factory()->create();
        $studentB = User::factory()->create();
        $submitted = $this->makeAttempt($quiz, $studentA, 'submitted', 4);
        $submitted->studentAnswers()->createMany([
            ['question_id' => $q1->id, 'option_id' => $right1->id],
            ['question_id' => $q2->id, 'option_id' => $right2->id],
        ]);
        $expired = $this->makeAttempt($quiz, $studentB, 'expired', 2);
        $expired->studentAnswers()->create(['question_id' => $q1->id, 'option_id' => $wrong1->id]);
        $active = $this->makeAttempt($quiz, $studentA, 'in_progress', null);
        $active->studentAnswers()->create(['question_id' => $q1->id, 'option_id' => $right1->id]);
        $this->actingAs($teacher, 'sanctum');

        $this->getJson("/api/quizzes/{$quiz->id}/attempts/{$expired->id}")
            ->assertOk()->assertJsonPath('data.questions.0.is_correct', false)
            ->assertJsonPath('data.questions.0.points_earned', 0)
            ->assertJsonPath('data.questions.0.correct_option.option_text', 'Right');
        $statsResponse = $this->getJson("/api/quizzes/{$quiz->id}/stats");
        $statsResponse
            ->assertOk()->assertJsonPath('data.total_points', 4)
            ->assertJsonPath('data.counts.total_attempts', 3)
            ->assertJsonPath('data.counts.submitted', 1)
            ->assertJsonPath('data.counts.expired', 1)
            ->assertJsonPath('data.counts.in_progress', 1)
            ->assertJsonPath('data.counts.distinct_students', 2)
            ->assertJsonPath('data.scores.average', 3)
            ->assertJsonPath('data.scores.average_percentage', 75)
            ->assertJsonPath('data.scores.pass_count', 2)
            ->assertJsonPath('data.score_distribution.2.count', 1)
            ->assertJsonPath('data.score_distribution.4.count', 1)
            ->assertJsonPath('data.questions.0.answered_count', 2)
            ->assertJsonPath('data.questions.0.correct_count', 1)
            ->assertJsonPath('data.questions.0.success_rate', 50)
            ->assertJsonPath('data.questions.0.options.0.selection_count', 1);
    }

    public function test_empty_quiz_stats_have_zero_counts_and_null_scores(): void
    {
        $teacher = $this->teacher();
        $quiz = Quiz::factory()->create(['teacher_id' => $teacher->id]);
        $this->addQuestion($quiz, points: 2);
        $this->actingAs($teacher, 'sanctum');
        $this->getJson("/api/quizzes/{$quiz->id}/stats")
            ->assertOk()->assertJsonPath('data.total_points', 2)
            ->assertJsonPath('data.counts.total_attempts', 0)
            ->assertJsonPath('data.counts.distinct_students', 0)
            ->assertJsonPath('data.scores.average', null)
            ->assertJsonPath('data.scores.pass_count', 0)
            ->assertJsonPath('data.score_distribution.0.count', 0)
            ->assertJsonPath('data.questions.0.answered_count', 0)
            ->assertJsonPath('data.questions.0.correct_count', 0)
            ->assertJsonPath('data.questions.0.success_rate', null)
            ->assertJsonPath('data.questions.0.options.0.selection_count', 0);
    }

    public function test_reporting_routes_enforce_owner_role_and_nested_attempt_scope(): void
    {
        $teacherA = $this->teacher();
        $teacherB = $this->teacher();
        $quizA = Quiz::factory()->create(['teacher_id' => $teacherA->id]);
        $quizB = Quiz::factory()->create(['teacher_id' => $teacherB->id]);
        $attempt = $this->makeAttempt($quizB, User::factory()->create(), 'submitted', 0);
        $this->actingAs($teacherA, 'sanctum');
        $this->getJson("/api/quizzes/{$quizA->id}/attempts")->assertOk();
        $this->get("/api/quizzes/{$quizA->id}/attempts/export")->assertOk();
        $this->getJson("/api/quizzes/{$quizA->id}/attempts/{$attempt->id}")->assertNotFound();
        $this->getJson("/api/quizzes/{$quizA->id}/stats")->assertOk();

        $this->actingAs($teacherB, 'sanctum');
        $this->getJson("/api/quizzes/{$quizA->id}/attempts")->assertForbidden();
        $this->getJson("/api/quizzes/{$quizA->id}/attempts/export")->assertForbidden();
        $this->getJson("/api/quizzes/{$quizA->id}/attempts/{$attempt->id}")->assertForbidden();
        $this->getJson("/api/quizzes/{$quizA->id}/stats")->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => UserRole::Student]), 'sanctum');
        $this->getJson("/api/quizzes/{$quizA->id}/attempts")->assertForbidden();
        $this->getJson("/api/quizzes/{$quizA->id}/attempts/export")->assertForbidden();
        $this->getJson("/api/quizzes/{$quizA->id}/attempts/{$attempt->id}")->assertForbidden();
        $this->getJson("/api/quizzes/{$quizA->id}/stats")->assertForbidden();
        auth()->forgetGuards();
        $this->getJson("/api/quizzes/{$quizA->id}/attempts")->assertUnauthorized();
        $this->getJson("/api/quizzes/{$quizA->id}/attempts/export")->assertUnauthorized();
        $this->getJson("/api/quizzes/{$quizA->id}/attempts/{$attempt->id}")->assertUnauthorized();
        $this->getJson("/api/quizzes/{$quizA->id}/stats")->assertUnauthorized();
    }

    public function test_csv_export_protects_formula_injection(): void
    {
        $teacher = $this->teacher();
        $quiz = Quiz::factory()->create(['teacher_id' => $teacher->id]);
        $this->addQuestion($quiz, points: 1);
        $student = User::factory()->create(['name' => '=HYPERLINK("https://bad")', 'email' => '+formula@example.test']);
        $this->makeAttempt($quiz, $student, 'submitted', 1);
        $this->actingAs($teacher, 'sanctum');
        $response = $this->get("/api/quizzes/{$quiz->id}/attempts/export")->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'+formula@example.test", $csv);
        $this->assertStringContainsString('student_name,student_email,score,total_points,percentage,status,submitted_at', $csv);
    }
}
