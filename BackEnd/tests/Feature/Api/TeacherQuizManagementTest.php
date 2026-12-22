<?php

namespace Tests\Feature\Api;

use App\Enums\UserRole;
use App\Models\Attempt;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherQuizManagementTest extends TestCase
{
    use RefreshDatabase;

    private function teacher(): User
    {
        return User::factory()->create(['role' => UserRole::Teacher]);
    }

    private function quizPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Algebra basics',
            'description' => 'Linear equations',
            'duration' => 30,
            'max_attempts' => 2,
            'show_corrections' => true,
        ], $overrides);
    }

    private function questionPayload(array $options = null): array
    {
        return [
            'question_text' => 'What is 2 + 2?',
            'points' => 1,
            'options' => $options ?? [
                ['option_text' => '4', 'is_correct' => true],
                ['option_text' => '5', 'is_correct' => false],
            ],
        ];
    }

    public function test_teacher_can_create_list_show_update_and_delete_their_quizzes(): void
    {
        $teacher = $this->teacher();
        $this->actingAs($teacher, 'sanctum');

        $created = $this->postJson('/api/quizzes', $this->quizPayload())
            ->assertCreated()->assertJsonPath('data.status', 'draft');
        $quizId = $created->json('data.id');

        $this->getJson('/api/quizzes')->assertOk()
            ->assertJsonPath('data.0.id', $quizId)
            ->assertJsonPath('data.0.questions_count', 0);
        $this->getJson("/api/quizzes/$quizId")->assertOk()->assertJsonPath('data.title', 'Algebra basics');
        $this->patchJson("/api/quizzes/$quizId", ['title' => 'Updated title'])
            ->assertOk()->assertJsonPath('data.title', 'Updated title');
        $this->deleteJson("/api/quizzes/$quizId")->assertOk();
    }

    public function test_students_and_unauthenticated_users_cannot_access_teacher_routes(): void
    {
        $quiz = Quiz::factory()->create(['teacher_id' => $this->teacher()->id]);
        $routes = [
            ['GET', '/api/quizzes'],
            ['POST', '/api/quizzes'],
            ['GET', "/api/quizzes/{$quiz->id}"],
            ['PUT', "/api/quizzes/{$quiz->id}"],
            ['DELETE', "/api/quizzes/{$quiz->id}"],
            ['POST', "/api/quizzes/{$quiz->id}/publish"],
            ['POST', "/api/quizzes/{$quiz->id}/unpublish"],
            ['POST', "/api/quizzes/{$quiz->id}/questions"],
        ];

        $question = $quiz->questions()->create(['question_text' => 'Question', 'points' => 1]);
        $question->options()->createMany([
            ['option_text' => 'Right', 'is_correct' => true],
            ['option_text' => 'Wrong', 'is_correct' => false],
        ]);
        $routes[] = ['PUT', "/api/questions/{$question->id}"];
        $routes[] = ['DELETE', "/api/questions/{$question->id}"];

        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }

        $this->actingAs(User::factory()->create(['role' => UserRole::Student]), 'sanctum');
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
    }

    public function test_teacher_b_cannot_view_or_modify_teacher_a_quiz(): void
    {
        $quiz = Quiz::factory()->create(['teacher_id' => $this->teacher()->id]);
        $this->actingAs($this->teacher(), 'sanctum');

        $this->getJson("/api/quizzes/{$quiz->id}")->assertForbidden();
        $this->patchJson("/api/quizzes/{$quiz->id}", ['title' => 'Stolen'])->assertForbidden();
        $this->deleteJson("/api/quizzes/{$quiz->id}")->assertForbidden();
    }

    public function test_question_creation_requires_two_to_four_options_and_exactly_one_correct(): void
    {
        $quiz = Quiz::factory()->create(['teacher_id' => $this->teacher()->id]);
        $this->actingAs(User::find($quiz->teacher_id), 'sanctum');

        foreach ([
            [['option_text' => 'Only', 'is_correct' => true]],
            [
                ['option_text' => 'A', 'is_correct' => true], ['option_text' => 'B', 'is_correct' => false],
                ['option_text' => 'C', 'is_correct' => false], ['option_text' => 'D', 'is_correct' => false],
                ['option_text' => 'E', 'is_correct' => false],
            ],
            [['option_text' => 'A', 'is_correct' => false], ['option_text' => 'B', 'is_correct' => false]],
            [['option_text' => 'A', 'is_correct' => true], ['option_text' => 'B', 'is_correct' => true]],
        ] as $options) {
            $this->postJson("/api/quizzes/{$quiz->id}/questions", $this->questionPayload($options))
                ->assertUnprocessable();
        }
    }

    public function test_publish_requires_questions_and_publishes_valid_quizzes(): void
    {
        $teacher = $this->teacher();
        $this->actingAs($teacher, 'sanctum');
        $quiz = Quiz::factory()->create(['teacher_id' => $teacher->id]);

        $this->postJson("/api/quizzes/{$quiz->id}/publish")->assertUnprocessable()
            ->assertJsonPath('message', 'The quiz cannot be published.');
        $question = $quiz->questions()->create(['question_text' => 'Invalid question', 'points' => 1]);
        $question->options()->createMany([
            ['option_text' => 'One', 'is_correct' => false],
            ['option_text' => 'Two', 'is_correct' => false],
        ]);
        $this->postJson("/api/quizzes/{$quiz->id}/publish")->assertUnprocessable()
            ->assertJsonFragment(['Question '.$question->id.' must have exactly one correct option.']);
        $question->options()->first()->update(['is_correct' => true]);
        $this->postJson("/api/quizzes/{$quiz->id}/publish")->assertOk()
            ->assertJsonPath('data.status', 'published');
    }

    public function test_question_options_can_be_replaced_and_question_edits_are_blocked_after_attempts(): void
    {
        $teacher = $this->teacher();
        $quiz = Quiz::factory()->create(['teacher_id' => $teacher->id]);
        $this->actingAs($teacher, 'sanctum');
        $question = $this->postJson("/api/quizzes/{$quiz->id}/questions", $this->questionPayload())
            ->assertCreated()->json('data');

        $this->putJson("/api/questions/{$question['id']}", $this->questionPayload([
            ['option_text' => 'New right answer', 'is_correct' => true],
            ['option_text' => 'New wrong answer', 'is_correct' => false],
            ['option_text' => 'Another wrong answer', 'is_correct' => false],
        ]))->assertOk()->assertJsonPath('data.options.0.option_text', 'New right answer');

        $this->makeAttempt($quiz, $this->teacher());
        $this->putJson("/api/questions/{$question['id']}", $this->questionPayload())->assertStatus(409);
        $this->deleteJson("/api/questions/{$question['id']}")->assertStatus(409);
        $this->deleteJson("/api/quizzes/{$quiz->id}")->assertStatus(409);
    }

    public function test_past_end_date_cannot_publish_and_in_progress_attempts_block_unpublish(): void
    {
        $teacher = $this->teacher();
        $this->actingAs($teacher, 'sanctum');
        $expiredQuiz = Quiz::factory()->create([
            'teacher_id' => $teacher->id,
            'end_date' => now()->subMinute(),
        ]);
        $question = $expiredQuiz->questions()->create(['question_text' => 'Ready?', 'points' => 1]);
        $question->options()->createMany([
            ['option_text' => 'Yes', 'is_correct' => true],
            ['option_text' => 'No', 'is_correct' => false],
        ]);
        $this->postJson("/api/quizzes/{$expiredQuiz->id}/publish")->assertUnprocessable();

        $quiz = Quiz::factory()->create([
            'teacher_id' => $teacher->id,
            'status' => \App\Enums\QuizStatus::Published,
        ]);
        $this->makeAttempt($quiz, User::factory()->create(['role' => UserRole::Student]));
        $this->postJson("/api/quizzes/{$quiz->id}/unpublish")->assertStatus(409);
        $this->assertSame(\App\Enums\QuizStatus::Published, $quiz->fresh()->status);
    }

    private function makeAttempt(Quiz $quiz, User $student): Attempt
    {
        return Attempt::create([
            'quiz_id' => $quiz->id,
            'student_id' => $student->id,
            'started_at' => now(),
            'deadline_at' => now()->addHour(),
            'status' => 'in_progress',
        ]);
    }
}
