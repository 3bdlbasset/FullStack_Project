<?php

namespace Tests\Feature\Api;

use App\Enums\AttemptStatus;
use App\Enums\QuizVisibility;
use App\Models\Attempt;
use App\Models\Quiz;
use App\Models\User;
use App\Services\AttemptGrader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DemoPopulateCommandTest extends TestCase
{
    use RefreshDatabase;

    private function populate(array $overrides = []): int
    {
        return Artisan::call('demo:populate', [
            '--teachers' => 2, '--students' => 24, '--quizzes-per-teacher' => 3,
            '--weeks' => 4, '--seed' => 441, ...$overrides,
        ]);
    }

    public function test_larger_population_adds_the_requested_users_and_quizzes(): void
    {
        $this->assertSame(0, $this->populate(['--teachers' => 1, '--students' => 10]));
        $this->assertSame(11, DB::table('users')->where('email', 'like', '%@demo.qcm.test')->count());
        $this->assertSame(3, DB::table('quizzes')->count());
        $this->assertSame(0, $this->populate(['--teachers' => 2, '--students' => 15]));
        $this->assertSame(17, DB::table('users')->where('email', 'like', '%@demo.qcm.test')->count());
        $this->assertSame(6, DB::table('quizzes')->count());
    }

    public function test_class_quizzes_are_assigned_and_historical_attempts_fit_their_windows(): void
    {
        $this->assertSame(0, $this->populate(['--teachers' => 3, '--students' => 30, '--quizzes-per-teacher' => 5]));
        foreach (Quiz::where('visibility', QuizVisibility::ClassesOnly)->with('classrooms.students', 'attempts')->get() as $quiz) {
            $this->assertNotEmpty($quiz->classrooms);
            foreach ($quiz->attempts as $attempt) {
                $this->assertTrue($quiz->classrooms->contains(fn ($class) => $class->students->contains('id', $attempt->student_id)));
            }
        }
        foreach (Attempt::with('quiz')->whereIn('status', [AttemptStatus::Submitted, AttemptStatus::Expired])->get() as $attempt) {
            $this->assertTrue($attempt->deadline_at->lte(now()));
            if ($attempt->quiz->start_date) $this->assertTrue($attempt->started_at->gte($attempt->quiz->start_date));
            if ($attempt->quiz->end_date) $this->assertTrue($attempt->deadline_at->lte($attempt->quiz->end_date));
        }
    }

    public function test_expanding_population_keeps_class_memberships_within_the_limit(): void
    {
        $this->assertSame(0, $this->populate(['--teachers' => 2, '--students' => 75, '--quizzes-per-teacher' => 1]));
        $this->assertSame(0, $this->populate(['--teachers' => 4, '--students' => 100, '--quizzes-per-teacher' => 1]));
        $this->assertSame(0, DB::table('classroom_student')->select('student_id')->groupBy('student_id')
            ->havingRaw('COUNT(*) > 2')->count());
    }

    public function test_purge_preserves_non_demo_students_work_on_demo_quizzes(): void
    {
        $this->populate();
        $student = User::factory()->create(['role' => 'student']);
        $quiz = Quiz::whereHas('teacher', fn ($query) => $query->where('email', 'like', '%@demo.qcm.test'))->firstOrFail();
        $attempt = $quiz->attempts()->create([
            'student_id' => $student->id, 'started_at' => now(), 'deadline_at' => now()->addMinutes(10),
            'status' => AttemptStatus::InProgress,
        ]);
        $this->assertSame(1, Artisan::call('demo:purge', ['--force' => true]));
        $this->assertDatabaseHas('attempts', ['id' => $attempt->id]);
        $this->assertDatabaseHas('quizzes', ['id' => $quiz->id]);
        $this->assertDatabaseHas('users', ['id' => $student->id]);
    }

    public function test_populate_is_repeatable_and_builds_consistent_demo_data(): void
    {
        $this->assertSame(0, $this->populate());
        $initial = [
            'users' => DB::table('users')->where('email', 'like', '%@demo.qcm.test')->count(),
            'quizzes' => DB::table('quizzes')->count(), 'questions' => DB::table('questions')->count(),
            'attempts' => DB::table('attempts')->count(), 'answers' => DB::table('student_answers')->count(),
        ];
        $this->assertSame(0, $this->populate());
        $this->assertSame($initial, [
            'users' => DB::table('users')->where('email', 'like', '%@demo.qcm.test')->count(),
            'quizzes' => DB::table('quizzes')->count(), 'questions' => DB::table('questions')->count(),
            'attempts' => DB::table('attempts')->count(), 'answers' => DB::table('student_answers')->count(),
        ]);

        $this->assertSame(26, $initial['users']);
        $this->assertGreaterThanOrEqual(6, $initial['quizzes']);
        $this->assertGreaterThan(0, DB::table('attempts')->where('status', AttemptStatus::InProgress->value)->count());
        $this->assertSame(1, DB::table('users')->where('email', 'like', '%@demo.qcm.test')->distinct()->count('password'));
        foreach (DB::table('questions')->get(['id']) as $question) {
            $this->assertGreaterThanOrEqual(2, DB::table('options')->where('question_id', $question->id)->count());
            $this->assertLessThanOrEqual(4, DB::table('options')->where('question_id', $question->id)->count());
            $this->assertSame(1, (int) DB::table('options')->where('question_id', $question->id)->where('is_correct', true)->count());
        }
        $this->assertSame(0, DB::table('attempts')->select('student_id', 'quiz_id')->groupBy('student_id', 'quiz_id')
            ->havingRaw('COUNT(*) > (SELECT max_attempts FROM quizzes WHERE quizzes.id = attempts.quiz_id)')->count());

        $this->assertSame(0, DB::table('student_answers as sa')->join('options as o', 'o.id', '=', 'sa.option_id')
            ->whereColumn('sa.question_id', '!=', 'o.question_id')->count());
        $this->assertSame(0, DB::table('student_answers')->select('attempt_id', 'question_id')->groupBy('attempt_id', 'question_id')->havingRaw('COUNT(*) > 1')->count());
        $grader = app(AttemptGrader::class);
        foreach (Attempt::query()->whereIn('status', [AttemptStatus::Submitted, AttemptStatus::Expired])->get() as $attempt) {
            $this->assertEquals($grader->score($attempt), (float) $attempt->score);
            $this->assertTrue($attempt->started_at->lte($attempt->deadline_at));
            if ($attempt->status === AttemptStatus::Expired) {
                $this->assertNull($attempt->submitted_at, 'Generated expired attempts use the allowed null submitted_at form.');
            } else {
                $this->assertNotNull($attempt->submitted_at);
                $this->assertTrue($attempt->submitted_at->between($attempt->started_at, $attempt->deadline_at));
            }
        }
        if (Schema::hasTable('classroom_student') && Schema::hasColumn('quizzes', 'visibility')) {
            foreach (Quiz::where('visibility', QuizVisibility::ClassesOnly)->with('classrooms.students')->get() as $quiz) {
                foreach ($quiz->attempts()->with('student')->get() as $attempt) {
                    $this->assertTrue($quiz->classrooms->contains(fn ($class) => $class->students->contains('id', $attempt->student_id)));
                }
            }
        }
    }

    public function test_purge_dry_run_preserves_rows_and_forced_purge_keeps_non_demo_records(): void
    {
        $this->populate();
        $owner = User::factory()->create(['role' => 'teacher']);
        $student = User::factory()->create(['role' => 'student']);
        $quiz = Quiz::factory()->create(['teacher_id' => $owner->id]);
        $attempt = $quiz->attempts()->create([
            'student_id' => $student->id, 'started_at' => now(), 'deadline_at' => now()->addMinutes(10),
            'status' => AttemptStatus::InProgress,
        ]);
        $before = [DB::table('users')->count(), DB::table('quizzes')->count(), DB::table('attempts')->count()];
        Artisan::call('demo:purge', ['--dry-run' => true]);
        $this->assertSame($before, [DB::table('users')->count(), DB::table('quizzes')->count(), DB::table('attempts')->count()]);
        $this->assertSame(0, Artisan::call('demo:purge', ['--force' => true]));
        $this->assertDatabaseHas('users', ['id' => $owner->id]);
        $this->assertDatabaseHas('users', ['id' => $student->id]);
        $this->assertDatabaseHas('quizzes', ['id' => $quiz->id]);
        $this->assertDatabaseHas('attempts', ['id' => $attempt->id]);
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('quizzes', 1);
        $this->assertDatabaseCount('attempts', 1);
    }

    public function test_both_commands_refuse_production_without_force(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertSame(1, Artisan::call('demo:populate', [
            '--teachers' => 1, '--students' => 1, '--quizzes-per-teacher' => 1,
        ]));
        $this->assertSame(1, Artisan::call('demo:purge'));
        $this->assertDatabaseCount('users', 0);
    }
}
