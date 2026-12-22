<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentQuizListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'duration' => $this->duration,
            'start_date' => $this->start_date?->toISOString(),
            'end_date' => $this->end_date?->toISOString(),
            'max_attempts' => $this->max_attempts,
            'question_count' => $this->question_count,
            'active_attempt_id' => $this->active_attempt_id,
            'last_attempt_id' => $this->last_attempt_id,
            'completed' => (bool) $this->completed,
            'availability' => $this->availability,
            'can_start' => $this->can_start,
            'attempts_used' => $this->attempts_used,
            'attempts_remaining' => $this->attempts_remaining,
            'classes' => $this->classes ?? [],
        ];
    }
}
