<?php

namespace Tests\Feature\Api;

use App\Enums\AttemptStatus;
use App\Enums\QuizStatus;
use App\Enums\UserRole;
use App\Models\Attempt;
use App\Models\Option;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StudentAttemptTest extends TestCase
{
    use RefreshDatabase;

    private function student(): User
    {
        return User::factory()->create(['role' => UserRole::Student]);
    }

    private function quiz(array $attributes = []): Quiz
    {
        return Quiz::factory()->create(array_merge([
            'status' => QuizStatus::Published,
            'duration' => 30,
            'max_attempts' => 2,
            'show_corrections' => true,
        ], $attributes));
    }

    /** @return array{question: Question, correct: Option, wrong: Option} */
    private function addQuestion(Quiz $quiz, string $text = 'Question', float $points = 1): array
    {
        $question = $quiz->questions()->create(['question_text' => $text, 'points' => $points]);
        $correct = $question->options()->create(['option_text' => 'Correct', 'is_correct' => true]);
        $wrong = $question->options()->create(['option_text' => 'Wrong', 'is_correct' => false]);

        return compact('question', 'correct', 'wrong');
    }

    private function start(Quiz $quiz): int
    {
        return $this->postJson("/api/student/quizzes/{$quiz->id}/attempts")
            ->assertCreated()->json('data.id');
    }

    private function makeAttempt(User $student, Quiz $quiz, array $attributes = []): Attempt
    {
        return $quiz->attempts()->create(array_merge([
            'student_id' => $student->id,
            'started_at' => now()->subMinute(),
            'deadline_at' => now()->addMinutes(10),
            'status' => AttemptStatus::InProgress,
        ], $attributes));
    }

    public function test_start_checks_availability_and_clamps_deadline_to_quiz_end(): void
    {
        $this->travelTo(Carbon::parse('2026-01-10 10:00:00'));
        $student = $this->student();
        $this->actingAs($student, 'sanctum');

        $draft = $this->quiz(['status' => QuizStatus::Draft]);
        $this->postJson("/api/student/quizzes/{$draft->id}/attempts")->assertNotFound();

        $upcoming = $this->quiz(['start_date' => now()->addHour()]);
        $this->postJson("/api/student/quizzes/{$upcoming->id}/attempts")->assertUnprocessable();

        $closed = $this->quiz(['end_date' => now()->subSecond()]);
        $this->postJson("/api/student/quizzes/{$closed->id}/attempts")->assertUnprocessable();

        $available = $this->quiz(['duration' => 45, 'end_date' => now()->addMinutes(12)]);
        $response = $this->postJson("/api/student/quizzes/{$available->id}/attempts")
            ->assertCreated()->assertJsonPath('data.status', 'in_progress');
        $this->assertSame(now()->addMinutes(12)->toISOString(), $response->json('data.deadline_at'));
        $this->assertArrayNotHasKey('is_correct', $response->json());
    }

    public function test_second_start_resumes_same_attempt_and_deadline(): void
    {
        $this->travelTo(Carbon::parse('2026-01-10 10:00:00'));
        $student = $this->student();
        $this->actingAs($student, 'sanctum');
        $quiz = $this->quiz();

        $first = $this->postJson("/api/student/quizzes/{$quiz->id}/attempts")->assertCreated();
        $this->travel(60)->seconds();
        $second = $this->postJson("/api/student/quizzes/{$quiz->id}/attempts")->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame($first->json('data.deadline_at'), $second->json('data.deadline_at'));
    }

    public function test_attempt_limit_counts_expired_attempts(): void
    {
        $student = $this->student();
        $this->actingAs($student, 'sanctum');
        $quiz = $this->quiz(['max_attempts' => 1]);
        $this->makeAttempt($student, $quiz, ['status' => AttemptStatus::Expired, 'submitted_at' => now()]);

        $this->postJson("/api/student/quizzes/{$quiz->id}/attempts")
            ->assertStatus(409)->assertJsonPath('message', 'No attempts left for this quiz.');
    }

    public function test_quiz_list_includes_availability_attempt_counts_and_hides_drafts(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 12:00:00'));
        $student = $this->student();
        $this->actingAs($student, 'sanctum');
        $upcoming = $this->quiz(['title' => 'Upcoming', 'start_date' => now()->addHour()]);
        $open = $this->quiz(['title' => 'Open', 'max_attempts' => 1]);
        $closed = $this->quiz(['title' => 'Closed', 'end_date' => now()->subMinute()]);
        $draft = $this->quiz(['title' => 'Draft', 'status' => QuizStatus::Draft]);
        $this->makeAttempt($student, $open, ['status' => AttemptStatus::Expired, 'submitted_at' => now()]);

        $response = $this->getJson('/api/student/quizzes')->assertOk();
        $this->assertSame('upcoming', collect($response->json('data'))->firstWhere('id', $upcoming->id)['availability']);
        $openData = collect($response->json('data'))->firstWhere('id', $open->id);
        $this->assertSame('open', $openData['availability']);
        $this->assertFalse($openData['can_start']);
        $this->assertSame(1, $openData['attempts_used']);
        $this->assertSame(0, $openData['attempts_remaining']);
        $this->assertSame('closed', collect($response->json('data'))->firstWhere('id', $closed->id)['availability']);
        $this->assertNull(collect($response->json('data'))->firstWhere('id', $draft->id));
        $this->getJson("/api/student/quizzes/{$draft->id}")->assertNotFound();
    }

    public function test_save_answer_can_overwrite_and_clear_and_never_returns_correctness(): void
    {
        $student = $this->student();
        $this->actingAs($student, 'sanctum');
        $quiz = $this->quiz();
        $pair = $this->addQuestion($quiz);
        $attemptId = $this->start($quiz);

        $answerUrl = "/api/student/attempts/$attemptId/answers";
        $this->putJson($answerUrl, [
            'question_id' => $pair['question']->id, 'option_id' => $pair['correct']->id,
        ])->assertOk()->assertJsonPath('data.option_id', $pair['correct']->id);
        $this->putJson($answerUrl, [
            'question_id' => $pair['question']->id, 'option_id' => $pair['wrong']->id,
        ])->assertOk()->assertJsonPath('data.option_id', $pair['wrong']->id);
        $cleared = $this->putJson($answerUrl, [
            'question_id' => $pair['question']->id, 'option_id' => null,
        ])->assertOk()->assertJsonPath('data.option_id', null);
        $this->assertArrayNotHasKey('is_correct', $cleared->json());
        $this->assertDatabaseHas('student_answers', [
            'attempt_id' => $attemptId, 'question_id' => $pair['question']->id, 'option_id' => null,
        ]);
    }

    public function test_saving_rejects_foreign_question_option_expired_and_finalized_attempts(): void
    {
        $student = $this->student();
        $this->actingAs($student, 'sanctum');
        $quiz = $this->quiz();
        $otherQuiz = $this->quiz();
        $question = $this->addQuestion($quiz);
        $otherQuestion = $this->addQuestion($otherQuiz);
        $attemptId = $this->start($quiz);
        $answerUrl = "/api/student/attempts/$attemptId/answers";

        $this->putJson($answerUrl, [
            'question_id' => $otherQuestion['question']->id,
            'option_id' => $otherQuestion['correct']->id,
        ])->assertUnprocessable();
        $this->putJson($answerUrl, [
            'question_id' => $question['question']->id,
            'option_id' => $otherQuestion['correct']->id,
        ])->assertUnprocessable();

        $attempt = Attempt::findOrFail($attemptId);
        $attempt->update(['deadline_at' => now()->subSecond()]);
        $this->putJson($answerUrl, [
            'question_id' => $question['question']->id, 'option_id' => $question['correct']->id,
        ])->assertStatus(409);
        $this->assertSame(AttemptStatus::Expired, $attempt->fresh()->status);

        $secondAttempt = $this->makeAttempt($student, $quiz);
        $secondAttempt->update(['status' => AttemptStatus::Submitted, 'submitted_at' => now(), 'score' => 0]);
        $this->putJson("/api/student/attempts/{$secondAttempt->id}/answers", [
            'question_id' => $question['question']->id, 'option_id' => $question['correct']->id,
        ])->assertStatus(409);
    }

    public function test_submit_grades_answers_once_and_result_obeys_correction_setting(): void
    {
        $student = $this->student();
        $this->actingAs($student, 'sanctum');
        $quiz = $this->quiz();
        $first = $this->addQuestion($quiz, 'Two points', 2);
        $second = $this->addQuestion($quiz, 'Three points', 3);
        $this->addQuestion($quiz, 'Four points', 4);
        $attemptId = $this->start($quiz);

        $this->putJson("/api/student/attempts/$attemptId/answers", [
            'question_id' => $first['question']->id, 'option_id' => $first['correct']->id,
        ])->assertOk();
        $this->putJson("/api/student/attempts/$attemptId/answers", [
            'question_id' => $second['question']->id, 'option_id' => $second['wrong']->id,
        ])->assertOk();

        $result = $this->postJson("/api/student/attempts/$attemptId/submit")->assertOk()
            ->assertJsonPath('data.score', 2)
            ->assertJsonPath('data.total_points', 9)
            ->assertJsonPath('data.percentage', 22.22)
            ->assertJsonPath('data.status', 'submitted');
        $this->assertTrue(collect($result->json('data.questions'))->contains(fn ($q) => $q['is_correct'] === true));
        $this->getJson("/api/student/attempts/$attemptId/result")->assertOk()
            ->assertJsonPath('data.questions.1.is_correct', false);

        $this->postJson("/api/student/attempts/$attemptId/submit", [
            'answers' => [['question_id' => $first['question']->id, 'option_id' => $first['wrong']->id]],
        ])->assertOk()->assertJsonPath('data.score', 2);

        $noCorrections = $this->quiz(['show_corrections' => false]);
        $pair = $this->addQuestion($noCorrections, 'No correction', 1);
        $noCorrectionAttempt = $this->start($noCorrections);
        $this->postJson("/api/student/attempts/$noCorrectionAttempt/submit", [
            'answers' => [['question_id' => $pair['question']->id, 'option_id' => $pair['correct']->id]],
        ])->assertOk()->assertJsonMissingPath('data.questions')->assertJsonMissingPath('data.is_correct');
    }

    public function test_submit_after_grace_expires_attempt_and_grades_only_saved_answers(): void
    {
        config(['attempts.submit_grace_seconds' => 5]);
        $this->travelTo(Carbon::parse('2026-02-01 10:00:00'));
        $student = $this->student();
        $this->actingAs($student, 'sanctum');
        $quiz = $this->quiz(['duration' => 1]);
        $pair = $this->addQuestion($quiz, points: 3);
        $attemptId = $this->start($quiz);
        $this->putJson("/api/student/attempts/$attemptId/answers", [
            'question_id' => $pair['question']->id, 'option_id' => $pair['correct']->id,
        ])->assertOk();

        $this->travel(66)->seconds();
        $this->postJson("/api/student/attempts/$attemptId/submit", [
            'answers' => [['question_id' => $pair['question']->id, 'option_id' => $pair['wrong']->id]],
        ])->assertOk()->assertJsonPath('data.status', 'expired')->assertJsonPath('data.score', 3);
    }

    public function test_expiry_command_finalizes_and_grades_overdue_attempts(): void
    {
        config(['attempts.submit_grace_seconds' => 5]);
        $student = $this->student();
        $quiz = $this->quiz();
        $pair = $this->addQuestion($quiz, points: 2);
        $attempt = $this->makeAttempt($student, $quiz, ['deadline_at' => now()->subSeconds(10)]);
        $attempt->studentAnswers()->create([
            'question_id' => $pair['question']->id, 'option_id' => $pair['correct']->id,
        ]);

        $this->artisan('attempts:expire')->assertSuccessful();
        $this->assertSame(AttemptStatus::Expired, $attempt->fresh()->status);
        $this->assertSame(2.0, (float) $attempt->fresh()->score);
    }

    public function test_in_progress_payloads_never_expose_correctness_and_result_waits_for_finalization(): void
    {
        $student = $this->student();
        $this->actingAs($student, 'sanctum');
        $quiz = $this->quiz();
        $pair = $this->addQuestion($quiz);
        $start = $this->postJson("/api/student/quizzes/{$quiz->id}/attempts")->assertCreated();
        $attemptId = $start->json('data.id');
        $this->assertArrayNotHasKey('is_correct', $start->json());

        $show = $this->getJson("/api/student/attempts/$attemptId")->assertOk();
        $this->assertArrayNotHasKey('is_correct', $show->json());
        $this->assertArrayNotHasKey('is_correct', $show->json('data.questions.0.options.0'));

        $answer = $this->putJson("/api/student/attempts/$attemptId/answers", [
            'question_id' => $pair['question']->id, 'option_id' => $pair['correct']->id,
        ])->assertOk();
        $this->assertArrayNotHasKey('is_correct', $answer->json());
        $this->getJson("/api/student/attempts/$attemptId/result")->assertStatus(409);
    }

    public function test_attempt_history_and_ownership_and_student_route_access(): void
    {
        $studentA = $this->student();
        $studentB = $this->student();
        $quiz = $this->quiz();
        $attempt = $this->makeAttempt($studentA, $quiz);
        $this->actingAs($studentA, 'sanctum');
        $this->getJson('/api/student/attempts')->assertOk()->assertJsonPath('data.0.id', $attempt->id);

        $this->actingAs($studentB, 'sanctum');
        $this->getJson("/api/student/attempts/{$attempt->id}")->assertForbidden();
        $this->postJson("/api/student/attempts/{$attempt->id}/submit")->assertForbidden();

        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $this->actingAs($teacher, 'sanctum');
        $routes = [
            ['GET', '/api/student/quizzes'],
            ['GET', "/api/student/quizzes/{$quiz->id}"],
            ['POST', "/api/student/quizzes/{$quiz->id}/attempts"],
            ['GET', '/api/student/attempts'],
            ['GET', "/api/student/attempts/{$attempt->id}"],
            ['PUT', "/api/student/attempts/{$attempt->id}/answers"],
            ['POST', "/api/student/attempts/{$attempt->id}/submit"],
            ['GET', "/api/student/attempts/{$attempt->id}/result"],
        ];
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }

        auth()->forgetGuards();
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }
    }
}
