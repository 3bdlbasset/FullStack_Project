<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentAttemptHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'quiz' => [
                'id' => $this->quiz->id,
                'title' => $this->quiz->title,
            ],
            'status' => $this->status->value,
            'started_at' => $this->started_at?->toISOString(),
            'deadline_at' => $this->deadline_at?->toISOString(),
            'submitted_at' => $this->submitted_at?->toISOString(),
            'score' => $this->score === null ? null : (float) $this->score,
        ];
    }
}
