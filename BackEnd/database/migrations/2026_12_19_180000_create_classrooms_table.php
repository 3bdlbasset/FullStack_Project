<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('classrooms')) {
            Schema::create('classrooms', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('teacher_id')->constrained('users')->restrictOnDelete();
                $table->string('name');
                $table->text('description')->nullable();
                $table->string('join_code', 8)->unique();
                $table->timestamp('archived_at')->nullable();
                $table->timestamps();
                $table->index('teacher_id');
            });
        }

        if (! Schema::hasTable('classroom_student')) {
            Schema::create('classroom_student', function (Blueprint $table): void {
                $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
                $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('joined_at');
                $table->unique(['classroom_id', 'student_id']);
                $table->index('student_id');
            });
        }

        if (! Schema::hasTable('classroom_quiz')) {
            Schema::create('classroom_quiz', function (Blueprint $table): void {
                $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
                $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
                $table->timestamp('assigned_at');
                $table->unique(['classroom_id', 'quiz_id']);
            });
        }

        if (Schema::hasTable('quizzes') && ! Schema::hasColumn('quizzes', 'visibility')) {
            Schema::table('quizzes', function (Blueprint $table): void {
                $table->string('visibility', 20)->default('all_students')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('quizzes') && Schema::hasColumn('quizzes', 'visibility')) {
            Schema::table('quizzes', fn (Blueprint $table) => $table->dropColumn('visibility'));
        }
        Schema::dropIfExists('classroom_quiz');
        Schema::dropIfExists('classroom_student');
        Schema::dropIfExists('classrooms');
    }
};
