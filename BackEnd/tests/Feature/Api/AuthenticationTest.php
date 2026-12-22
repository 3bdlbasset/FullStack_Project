<?php

namespace Tests\Feature\Api;

use App\Enums\UserRole;
use App\Http\Middleware\EnsureUserHasRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registers_teacher_and_student_with_tokens(): void
    {
        foreach (['teacher', 'student'] as $role) {
            if ($role === 'teacher') {
                config(['registration.teacher_invite_code' => 'TeacherOnly#42']);
            }
            $payload = [
                'name' => ucfirst($role),
                'email' => "$role@example.com",
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => $role,
            ];
            if ($role === 'teacher') {
                $payload['invite_code'] = 'TeacherOnly#42';
            }
            $response = $this->postJson('/api/register', $payload);

            $response->assertCreated()
                ->assertJsonPath('user.role', $role)
                ->assertJsonPath('user.email', "$role@example.com")
                ->assertJsonStructure(['user' => ['id', 'name', 'email', 'role'], 'token'])
                ->assertJsonMissingPath('user.password');
        }
    }

    public function test_teacher_registration_requires_a_configured_matching_invite_code(): void
    {
        $teacher = [
            'name' => 'Invited Teacher', 'email' => 'invited@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123', 'role' => 'teacher',
        ];

        config(['registration.teacher_invite_code' => '']);
        $this->postJson('/api/register', $teacher)->assertUnprocessable()
            ->assertJsonValidationErrors('invite_code');

        config(['registration.teacher_invite_code' => 'TeacherOnly#42']);
        $this->postJson('/api/register', [...$teacher, 'email' => 'wrong@example.com', 'invite_code' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors('invite_code');
        $this->postJson('/api/register', [...$teacher, 'email' => 'accepted@example.com', 'invite_code' => 'TeacherOnly#42'])
            ->assertCreated()->assertJsonPath('user.role', 'teacher');
    }

    public function test_teacher_creation_command_validates_input_and_prompts_for_password(): void
    {
        $this->artisan('user:make-teacher', ['name' => 'CLI Teacher', 'email' => 'cli@example.com'])
            ->expectsQuestion('Password', 'SecurePass123')
            ->expectsQuestion('Confirm password', 'SecurePass123')
            ->expectsOutputToContain('Teacher account created')
            ->assertExitCode(0);
        $this->assertDatabaseHas('users', ['email' => 'cli@example.com', 'role' => 'teacher']);

        $this->artisan('user:make-teacher', ['name' => 'Duplicate', 'email' => 'cli@example.com'])
            ->expectsQuestion('Password', 'SecurePass123')
            ->expectsQuestion('Confirm password', 'SecurePass123')
            ->assertExitCode(1);
    }

    public function test_sanctum_token_expiration_configuration_is_used_when_creating_tokens(): void
    {
        config(['sanctum.expiration' => 135]);
        $user = User::factory()->create();
        $plainTextToken = $user->createToken('expiry-test')->plainTextToken;

        $this->travel(136)->minutes();
        $this->withToken($plainTextToken)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_registration_rejects_duplicate_email_weak_or_unconfirmed_password_and_invalid_role(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $valid = [
            'name' => 'Student', 'email' => 'taken@example.com',
            'password' => 'password123', 'password_confirmation' => 'password123', 'role' => 'student',
        ];
        $this->postJson('/api/register', $valid)->assertUnprocessable()->assertJsonValidationErrors('email');

        $weak = [...$valid, 'email' => 'weak@example.com', 'password' => 'short', 'password_confirmation' => 'short'];
        $this->postJson('/api/register', $weak)->assertUnprocessable()->assertJsonValidationErrors('password');

        $unconfirmed = [...$valid, 'email' => 'confirm@example.com', 'password_confirmation' => 'different'];
        $this->postJson('/api/register', $unconfirmed)->assertUnprocessable()->assertJsonValidationErrors('password');

        $invalidRole = [...$valid, 'email' => 'role@example.com', 'role' => 'admin'];
        $this->postJson('/api/register', $invalidRole)->assertUnprocessable()->assertJsonValidationErrors('role');
    }

    public function test_login_returns_a_token_and_rejects_wrong_credentials_generically(): void
    {
        User::factory()->create(['email' => 'login@example.com', 'password' => 'password123']);

        $this->postJson('/api/login', ['email' => 'login@example.com', 'password' => 'password123'])
            ->assertOk()->assertJsonStructure(['user', 'token']);

        $this->postJson('/api/login', ['email' => 'login@example.com', 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'These credentials do not match our records.']);

        $this->postJson('/api/login', ['email' => 'missing@example.com', 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'These credentials do not match our records.']);
    }

    public function test_me_requires_a_valid_token_and_returns_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.role', $user->role->value);
        $this->flushHeaders();
        app('auth')->forgetGuards();
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;
        $otherToken = $user->createToken('other')->plainTextToken;

        $this->withToken($token)->postJson('/api/logout')->assertOk();
        $this->flushHeaders();
        app('auth')->forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
        $this->flushHeaders();
        app('auth')->forgetGuards();
        $this->withToken($otherToken)->getJson('/api/me')->assertOk();
    }

    public function test_role_middleware_allows_matching_role_and_forbids_other_roles(): void
    {
        Route::middleware(['auth:sanctum', EnsureUserHasRole::class.':teacher,student'])
            ->get('/api/test-role', fn () => response()->json(['ok' => true]));

        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $student = User::factory()->create(['role' => UserRole::Student]);

        $this->actingAs($teacher, 'sanctum')->getJson('/api/test-role')->assertOk();
        $this->actingAs($student, 'sanctum')->getJson('/api/test-role')->assertOk();

        Route::middleware(['auth:sanctum', EnsureUserHasRole::class.':teacher'])
            ->get('/api/test-teacher', fn () => response()->json(['ok' => true]));
        $this->actingAs($student, 'sanctum')->getJson('/api/test-teacher')->assertForbidden();
        $this->actingAs($teacher, 'sanctum')->getJson('/api/test-teacher')->assertOk();
    }
}
