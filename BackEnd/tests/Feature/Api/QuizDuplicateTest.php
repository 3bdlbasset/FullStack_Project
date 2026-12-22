<?php

namespace Tests\Feature\Api;

use App\Enums\AttemptStatus;
use App\Enums\QuizStatus;
use App\Enums\UserRole;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuizDuplicateTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_duplicate_quiz_questions_and_options_as_a_draft_without_attempts(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $student = User::factory()->create(['role' => UserRole::Student]);
        $quiz = Quiz::factory()->create([
            'teacher_id' => $teacher->id, 'title' => 'Original', 'status' => QuizStatus::Published,
            'start_date' => now()->subDay(), 'end_date' => now()->addDay(),
        ]);
        $question = $quiz->questions()->create(['question_text' => 'Cloned question', 'points' => 3]);
        $question->options()->create(['option_text' => 'Correct', 'is_correct' => true]);
        $question->options()->create(['option_text' => 'Wrong', 'is_correct' => false]);
        $quiz->attempts()->create([
            'student_id' => $student->id, 'started_at' => now()->subHour(), 'deadline_at' => now()->subMinute(),
            'submitted_at' => now()->subMinute(), 'score' => 3, 'status' => AttemptStatus::Submitted,
        ]);

        $this->actingAs($teacher, 'sanctum')->postJson("/api/quizzes/{$quiz->id}/duplicate")
            ->assertCreated()->assertJsonPath('data.title', 'Copy of Original')
            ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.start_date', null)
            ->assertJsonPath('data.end_date', null)->assertJsonPath('data.attempts_count', 0)
            ->assertJsonPath('data.questions_count', 1)->assertJsonPath('data.questions.0.question_text', 'Cloned question')
            ->assertJsonCount(2, 'data.questions.0.options');
        $copy = Quiz::query()->where('title', 'Copy of Original')->firstOrFail();
        $this->assertSame(1, $copy->questions()->first()->options()->where('is_correct', true)->count());

        $otherTeacher = User::factory()->create(['role' => UserRole::Teacher]);
        $this->actingAs($otherTeacher, 'sanctum')->postJson("/api/quizzes/{$quiz->id}/duplicate")->assertForbidden();
        $this->actingAs($student, 'sanctum')->postJson("/api/quizzes/{$quiz->id}/duplicate")->assertForbidden();
        $this->flushHeaders();
        app('auth')->forgetGuards();
        $this->postJson("/api/quizzes/{$quiz->id}/duplicate")->assertUnauthorized();
    }
}
