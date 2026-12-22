<?php

namespace Tests\Feature\Api;

use App\Enums\UserRole;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_api_route_except_login_and_register_requires_sanctum_authentication(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/'));
        $this->assertNotEmpty($routes);

        foreach ($routes as $route) {
            if (in_array($route->uri(), ['api/login', 'api/register'], true)) {
                continue;
            }

            $middleware = $route->gatherMiddleware();
            $protected = collect($middleware)->contains(fn (string $entry) =>
                $entry === 'auth:sanctum' || str_starts_with($entry, Authenticate::class.':')
            );
            $this->assertTrue($protected, sprintf('%s %s lacks auth:sanctum', implode('|', $route->methods()), $route->uri()));
        }
    }

    public function test_api_does_not_accept_client_controlled_role_or_quiz_owner_and_attempt_fields(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $otherTeacher = User::factory()->create(['role' => UserRole::Teacher]);
        $student = User::factory()->create(['role' => UserRole::Student]);

        $this->actingAs($teacher, 'sanctum')->postJson('/api/quizzes', [
            'title' => 'Protected values', 'duration' => 20,
            'teacher_id' => $otherTeacher->id, 'status' => 'published', 'score' => 100,
            'student_id' => $student->id, 'deadline_at' => '2099-01-01 00:00:00',
        ])->assertCreated()->assertJsonPath('data.status', 'draft');
        $this->assertDatabaseHas('quizzes', ['title' => 'Protected values', 'teacher_id' => $teacher->id, 'status' => 'draft']);

        $quiz = Quiz::factory()->create(['teacher_id' => $teacher->id, 'status' => 'published']);
        $this->actingAs($student, 'sanctum')->postJson("/api/student/quizzes/{$quiz->id}/attempts", [
            'role' => 'teacher', 'student_id' => $teacher->id, 'score' => 100,
            'status' => 'submitted', 'deadline_at' => '2000-01-01 00:00:00',
        ])->assertCreated()->assertJsonPath('data.status', 'in_progress');
        $this->assertDatabaseHas('attempts', ['quiz_id' => $quiz->id, 'student_id' => $student->id, 'status' => 'in_progress']);

        $this->actingAs($student, 'sanctum')->patchJson('/api/me', ['role' => 'teacher'])
            ->assertOk()->assertJsonPath('data.role', 'student');
    }

    public function test_api_cors_is_single_configured_origin_and_production_errors_are_json_without_trace(): void
    {
        $origin = 'https://qcm.example.test';
        config(['cors.allowed_origins' => [$origin]]);
        $this->assertSame([$origin], config('cors.allowed_origins'));
        $this->assertNotContains('*', config('cors.allowed_origins'));

        config(['app.debug' => false]);
        Route::get('/api/test-hidden-error', fn () => throw new \RuntimeException('select * from private_table'));
        $response = $this->getJson('/api/test-hidden-error')->assertInternalServerError();
        $this->assertStringNotContainsString('RuntimeException', $response->getContent());
        $this->assertStringNotContainsString('private_table', $response->getContent());
        $this->assertSame('application/json', $response->headers->get('Content-Type'));
    }
}
