<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('attempts', function (Blueprint $table): void {
            $table->index(['quiz_id', 'status', 'submitted_at'], 'attempts_quiz_status_submitted_index');
        });
    }

    public function down(): void
    {
        Schema::table('attempts', function (Blueprint $table): void {
            $table->dropIndex('attempts_quiz_status_submitted_index');
        });
    }
};
