<?php

namespace Tests\Feature\Api;

use App\Enums\AttemptStatus;
use App\Enums\QuizStatus;
use App\Enums\UserRole;
use App\Models\Attempt;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentApiAdditionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_quiz_list_adds_question_count_and_active_attempt_id_with_one_page_lookup(): void
    {
        $student = User::factory()->create(['role' => UserRole::Student]);
        $this->actingAs($student, 'sanctum');
        $quizzes = collect(range(1, 8))->map(fn ($number) => Quiz::factory()->create([
            'status' => QuizStatus::Published,
            'title' => "Quiz $number",
        ]));
        $quizzes->each(function (Quiz $quiz, int $index) use ($student): void {
            $quiz->questions()->create(['question_text' => 'Question', 'points' => 2]);
            if ($index === 3) {
                $quiz->attempts()->create([
                    'student_id' => $student->id,
                    'started_at' => now(),
                    'deadline_at' => now()->addMinutes(5),
                    'status' => AttemptStatus::InProgress,
                ]);
            }
        });

        $activeLookups = 0;
        DB::listen(function (QueryExecuted $query) use (&$activeLookups): void {
            if (str_contains(strtolower($query->sql), 'select "id", "quiz_id" from "attempts"')
                && str_contains(strtolower($query->sql), 'deadline_at')) {
                $activeLookups++;
            }
        });

        $response = $this->getJson('/api/student/quizzes')->assertOk();
        $items = collect($response->json('data'));
        $this->assertCount(8, $items);
        $items->each(function (array $item) use ($quizzes): void {
            $this->assertSame(1, $item['question_count']);
            $this->assertArrayHasKey('active_attempt_id', $item);
        });
        $active = $items->firstWhere('active_attempt_id', '!=', null);
        $this->assertSame($quizzes[3]->id, $active['id']);
        $this->assertSame(1, $activeLookups);
    }

    public function test_result_adds_quiz_attempts_remaining_and_retry_availability_and_history_has_quiz_id(): void
    {
        $student = User::factory()->create(['role' => UserRole::Student]);
        $quiz = Quiz::factory()->create(['status' => QuizStatus::Published, 'max_attempts' => 3]);
        $quiz->questions()->create(['question_text' => 'One point', 'points' => 1]);
        $attempt = $quiz->attempts()->create([
            'student_id' => $student->id,
            'started_at' => now()->subMinute(),
            'deadline_at' => now()->subSecond(),
            'submitted_at' => now(),
            'score' => 1,
            'status' => AttemptStatus::Submitted,
        ]);

        $this->actingAs($student, 'sanctum');
        $this->getJson("/api/student/attempts/{$attempt->id}/result")
            ->assertOk()
            ->assertJsonPath('data.quiz.id', $quiz->id)
            ->assertJsonPath('data.quiz.title', $quiz->title)
            ->assertJsonPath('data.max_attempts', 3)
            ->assertJsonPath('data.attempts_remaining', 2)
            ->assertJsonPath('data.can_retry', true);
        $quiz->update(['max_attempts' => 1]);
        $this->getJson("/api/student/attempts/{$attempt->id}/result")
            ->assertOk()->assertJsonPath('data.attempts_remaining', 0)->assertJsonPath('data.can_retry', false);
        $quiz->update(['max_attempts' => 3, 'end_date' => now()->subSecond()]);
        $this->getJson("/api/student/attempts/{$attempt->id}/result")
            ->assertOk()->assertJsonPath('data.can_retry', false);
        $this->getJson('/api/student/attempts')->assertOk()
            ->assertJsonPath('data.0.quiz.id', $quiz->id)
            ->assertJsonPath('data.0.quiz.title', $quiz->title);
    }

    public function test_student_quiz_filters_separate_completed_from_closed_and_include_latest_result_id(): void
    {
        $student = User::factory()->create(['role' => UserRole::Student]);
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $completedOpen = Quiz::factory()->create([
            'teacher_id' => $teacher->id, 'status' => QuizStatus::Published,
            'title' => 'Finished but open', 'max_attempts' => 1,
        ]);
        $latest = $completedOpen->attempts()->create([
            'student_id' => $student->id, 'started_at' => now()->subHour(), 'deadline_at' => now()->subMinutes(20),
            'submitted_at' => now()->subMinutes(20), 'score' => 1, 'status' => AttemptStatus::Submitted,
        ]);
        $completedClosed = Quiz::factory()->create([
            'teacher_id' => $teacher->id, 'status' => QuizStatus::Published,
            'title' => 'Finished and closed', 'max_attempts' => 2, 'end_date' => now()->subDay(),
        ]);
        $completedClosed->attempts()->create([
            'student_id' => $student->id, 'started_at' => now()->subDays(2), 'deadline_at' => now()->subDays(2)->addMinutes(30),
            'submitted_at' => now()->subDays(2)->addMinutes(20), 'score' => 0, 'status' => AttemptStatus::Submitted,
        ]);
        Quiz::factory()->create([
            'teacher_id' => $teacher->id, 'status' => QuizStatus::Published,
            'title' => 'Closed without attempts', 'end_date' => now()->subDay(),
        ]);

        $this->actingAs($student, 'sanctum')->getJson('/api/student/quizzes?availability=completed')
            ->assertOk()->assertJsonPath('meta.total', 2);
        $items = collect($this->getJson('/api/student/quizzes?availability=completed')->json('data'));
        $this->assertTrue($items->every(fn (array $item) => $item['completed']));
        $this->assertSame($latest->id, $items->firstWhere('id', $completedOpen->id)['last_attempt_id']);
        $this->getJson('/api/student/quizzes?availability=closed')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'Closed without attempts');
        $this->getJson('/api/student/quizzes?search=Finished')->assertOk()->assertJsonPath('meta.total', 2);
    }
}
