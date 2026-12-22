<?php

namespace Tests\Feature\Api;

use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_is_idempotent_and_builds_published_quiz_attempts(): void
    {
        Artisan::call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
        $output = Artisan::output();
        $this->assertStringContainsString('teacher@qcm.test', $output);
        $this->assertStringContainsString('DemoTeacher123!', $output);
        $this->assertStringContainsString('DemoStudent123!', $output);
        Artisan::call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);

        $this->assertDatabaseCount('users', 6);
        $this->assertDatabaseCount('quizzes', 3);
        $this->assertDatabaseCount('classrooms', 2);
        $this->assertDatabaseCount('classroom_student', 6);
        $this->assertDatabaseCount('classroom_quiz', 2);
        $this->assertDatabaseCount('questions', 16);
        $this->assertDatabaseCount('attempts', 9);
        $this->assertDatabaseHas('users', ['email' => 'teacher@qcm.test', 'role' => 'teacher']);
        $this->assertDatabaseHas('quizzes', ['title' => 'Demo: Applied Knowledge Check', 'show_corrections' => 0]);
        $this->assertDatabaseHas('quizzes', ['title' => 'Demo: Foundations of Evaluation', 'visibility' => 'classes_only']);
        $this->assertGreaterThan(0, (float) \DB::table('attempts')->max('score'));
        $this->assertDatabaseHas('attempts', ['status' => 'in_progress']);
        $this->assertNotNull(\DB::table('quizzes')->where('title', 'Demo: Foundations of Evaluation')->value('end_date'));
        $this->assertSame(1, (int) \DB::table('options')->where('question_id', 1)->where('is_correct', true)->count());
    }

    public function test_demo_seeder_refuses_production_without_force(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        app(DemoSeeder::class)->run();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('quizzes', 0);
    }
}
