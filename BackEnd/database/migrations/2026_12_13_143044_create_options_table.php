<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->string('option_text', 500);
            $table->boolean('is_correct')->default(false);
            $table->timestamps();

            // Nécessaire pour la FK composite de student_answers
            $table->unique(['id', 'question_id']);
        });

        if (DB::getDriverName() === 'sqlite') {
            DB::statement('CREATE UNIQUE INDEX options_one_correct_per_question ON options (question_id) WHERE is_correct = 1');
        } elseif (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE options
                ADD COLUMN correct_question_id BIGINT UNSIGNED
                GENERATED ALWAYS AS (IF(is_correct, question_id, NULL)) STORED,
                ADD UNIQUE KEY options_one_correct_per_question (correct_question_id)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('options');
    }
};
