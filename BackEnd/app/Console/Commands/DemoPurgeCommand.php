<?php

namespace App\Console\Commands;

use App\Models\Classroom;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DemoPurgeCommand extends Command
{
    protected $signature = 'demo:purge {--dry-run} {--force}';
    protected $description = 'Remove only demo-domain users and their generated dependent data.';

    public function handle(): int
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('Refusing to purge demo data in production. Pass --force only for an explicitly approved demo environment.');
            return self::FAILURE;
        }
        if (app()->environment('production')) $this->warn('Production override enabled: only @demo.qcm.test users and related demo-owned records are candidates.');

        $userIds = User::where('email', 'like', '%@demo.qcm.test')->pluck('id');
        $quizIds = Quiz::whereIn('teacher_id', $userIds)->pluck('id');
        $classIds = Schema::hasTable('classrooms')
            ? Classroom::whereIn('teacher_id', $userIds)->pluck('id') : collect();
        $attemptIds = DB::table('attempts')->whereIn('student_id', $userIds)->orWhereIn('quiz_id', $quizIds)->pluck('id');
        $otherAttempts = DB::table('attempts')->whereIn('quiz_id', $quizIds)->whereNotIn('student_id', $userIds)->count();
        $otherEnrollments = Schema::hasTable('classroom_student')
            ? DB::table('classroom_student')->whereIn('classroom_id', $classIds)->whereNotIn('student_id', $userIds)->count() : 0;

        $counts = [
            'student_answers' => DB::table('student_answers')->whereIn('attempt_id', $attemptIds)->count(),
            'attempts' => $attemptIds->count(),
            'classroom_student' => Schema::hasTable('classroom_student')
                ? DB::table('classroom_student')->whereIn('classroom_id', $classIds)->orWhereIn('student_id', $userIds)->count() : 0,
            'classroom_quiz' => Schema::hasTable('classroom_quiz')
                ? DB::table('classroom_quiz')->whereIn('classroom_id', $classIds)->orWhereIn('quiz_id', $quizIds)->count() : 0,
            'options' => DB::table('options')->join('questions', 'questions.id', '=', 'options.question_id')->whereIn('questions.quiz_id', $quizIds)->count(),
            'questions' => DB::table('questions')->whereIn('quiz_id', $quizIds)->count(),
            'quizzes' => $quizIds->count(),
            'classrooms' => $classIds->count(),
            'personal_access_tokens' => Schema::hasTable('personal_access_tokens')
                ? DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $userIds)->count() : 0,
            'users' => $userIds->count(),
        ];
        $this->table(['Demo data type', 'Rows'], collect($counts)->map(fn ($count, $table) => [$table, $count])->values()->all());
        if ($otherAttempts || $otherEnrollments) {
            $this->error('Purge blocked because non-demo students have attempts or enrollments on demo-owned records.');
            return self::FAILURE;
        }
        if ($this->option('dry-run')) {
            $this->info('Dry run only. No records were deleted.');
            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->confirm('Delete these demo-domain records and their generated dependent data?')) {
            $this->info('Purge cancelled.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($userIds, $quizIds, $classIds, $attemptIds): void {
            DB::table('student_answers')->whereIn('attempt_id', $attemptIds)->delete();
            DB::table('attempts')->whereIn('id', $attemptIds)->delete();
            if (Schema::hasTable('classroom_student')) {
                DB::table('classroom_student')->whereIn('classroom_id', $classIds)->orWhereIn('student_id', $userIds)->delete();
            }
            if (Schema::hasTable('classroom_quiz')) {
                DB::table('classroom_quiz')->whereIn('classroom_id', $classIds)->orWhereIn('quiz_id', $quizIds)->delete();
            }
            DB::table('options')->whereIn('question_id', DB::table('questions')->select('id')->whereIn('quiz_id', $quizIds))->delete();
            DB::table('questions')->whereIn('quiz_id', $quizIds)->delete();
            DB::table('quizzes')->whereIn('id', $quizIds)->delete();
            if (Schema::hasTable('classrooms')) DB::table('classrooms')->whereIn('id', $classIds)->delete();
            if (Schema::hasTable('personal_access_tokens')) {
                DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $userIds)->delete();
            }
            DB::table('users')->whereIn('id', $userIds)->where('email', 'like', '%@demo.qcm.test')->delete();
        });

        $this->info('Demo data purged. Users outside @demo.qcm.test were not selected for deletion.');
        return self::SUCCESS;
    }
}
