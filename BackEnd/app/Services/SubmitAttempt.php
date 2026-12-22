<?php

namespace App\Services;

use App\Enums\AttemptStatus;
use App\Models\Attempt;
use Illuminate\Support\Facades\DB;

class SubmitAttempt
{
    public function __construct(
        private readonly AttemptFinalizer $finalizer,
        private readonly AnswerWriter $writer,
    ) {
    }

    public function submit(Attempt $attempt, array $answers = []): Attempt
    {
        return DB::transaction(function () use ($attempt, $answers): Attempt {
            $attempt = Attempt::query()->lockForUpdate()->findOrFail($attempt->id);
            if ($attempt->status !== AttemptStatus::InProgress) {
                return $attempt->load('quiz');
            }

            $graceDeadline = $attempt->deadline_at->copy()
                ->addSeconds((int) config('attempts.submit_grace_seconds', 5));

            if (now()->gt($graceDeadline)) {
                return $this->finalizer->finalize($attempt, AttemptStatus::Expired)->load('quiz');
            }

            foreach ($answers as $answer) {
                $this->writer->upsert($attempt, $answer);
            }

            return $this->finalizer->finalize($attempt, AttemptStatus::Submitted)->load('quiz');
        });
    }
}
