<?php

namespace App\Services;

use App\Enums\AttemptStatus;
use App\Models\Attempt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AttemptFinalizer
{
    public function __construct(private readonly AttemptGrader $grader)
    {
    }

    public function finalize(Attempt $attempt, AttemptStatus $status): Attempt
    {
        if ($attempt->status !== AttemptStatus::InProgress) {
            return $attempt;
        }

        $attempt->forceFill([
            'score' => $this->grader->score($attempt),
            'submitted_at' => now(),
            'status' => $status,
        ])->save();

        return $attempt->refresh();
    }

    public function expireIfPast(Attempt $attempt): Attempt
    {
        return DB::transaction(function () use ($attempt): Attempt {
            $locked = Attempt::query()->lockForUpdate()->findOrFail($attempt->id);
            if ($locked->status === AttemptStatus::InProgress && $locked->deadline_at->lt(now())) {
                return $this->finalize($locked, AttemptStatus::Expired);
            }

            return $locked;
        });
    }

    public function expireOverdue(?int $studentId = null): int
    {
        $cutoff = now()->subSeconds((int) config('attempts.submit_grace_seconds', 5));
        return $this->expireBefore($cutoff, $studentId);
    }

    public function expirePastDeadlines(?int $studentId = null): int
    {
        return $this->expireBefore(now(), $studentId);
    }

    private function expireBefore(Carbon $cutoff, ?int $studentId): int
    {
        $query = Attempt::query()
            ->where('status', AttemptStatus::InProgress->value)
            ->where('deadline_at', '<', $cutoff)
            ->when($studentId, fn ($query) => $query->where('student_id', $studentId));
        $expired = 0;

        $query->select('id')->orderBy('id')->chunkById(100, function ($attempts) use ($cutoff, &$expired): void {
            foreach ($attempts as $candidate) {
                DB::transaction(function () use ($candidate, $cutoff, &$expired): void {
                    $attempt = Attempt::query()->lockForUpdate()->find($candidate->id);
                    if ($attempt && $attempt->status === AttemptStatus::InProgress
                        && $attempt->deadline_at->lt($cutoff)) {
                        $this->finalize($attempt, AttemptStatus::Expired);
                        $expired++;
                    }
                });
            }
        });

        return $expired;
    }
}
