<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeacherQuizAttemptResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $totalPoints = (float) $this->total_points_value;
        $inProgress = $this->status->value === 'in_progress';
        $score = $this->score === null ? null : (float) $this->score;

        return [
            'id' => $this->id,
            'student' => [
                'id' => $this->student->id,
                'name' => $this->student->name,
                'email' => $this->student->email,
            ],
            'status' => $this->status->value,
            'score' => $score,
            'total_points' => $totalPoints,
            'percentage' => $inProgress ? null : ($totalPoints > 0 ? round(($score / $totalPoints) * 100, 2) : 0.0),
            'started_at' => $this->started_at?->toISOString(),
            'submitted_at' => $this->submitted_at?->toISOString(),
            'duration_seconds' => $inProgress || ! $this->submitted_at
                ? null
                : max(0, $this->started_at->diffInSeconds($this->submitted_at)),
        ];
    }
}
