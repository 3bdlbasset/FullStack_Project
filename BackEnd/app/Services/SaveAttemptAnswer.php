<?php

namespace App\Services;

use App\Enums\AttemptStatus;
use App\Models\Attempt;
use Illuminate\Support\Facades\DB;

class SaveAttemptAnswer
{
    public function __construct(
        private readonly AttemptFinalizer $finalizer,
        private readonly AnswerWriter $writer,
    ) {
    }

    /** @return array{attempt: Attempt, saved: bool} */
    public function save(Attempt $attempt, array $answer): array
    {
        return DB::transaction(function () use ($attempt, $answer): array {
            $attempt = Attempt::query()->lockForUpdate()->findOrFail($attempt->id);

            if ($attempt->status !== AttemptStatus::InProgress) {
                return ['attempt' => $attempt, 'saved' => false];
            }

            if ($attempt->deadline_at->lt(now())) {
                $this->finalizer->finalize($attempt, AttemptStatus::Expired);

                return ['attempt' => $attempt->refresh(), 'saved' => false];
            }

            $this->writer->upsert($attempt, $answer);

            return ['attempt' => $attempt->refresh(), 'saved' => true];
        });
    }
}
