<?php

namespace App\Http\Resources;

use App\Enums\AttemptStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentAttemptResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $inProgress = $this->status === AttemptStatus::InProgress;

        return [
            'id' => $this->id,
            'quiz_id' => $this->quiz_id,
            'status' => $this->status->value,
            'started_at' => $this->started_at?->toISOString(),
            'deadline_at' => $this->deadline_at?->toISOString(),
            'remaining_seconds' => $inProgress
                ? max(0, (int) now()->diffInSeconds($this->deadline_at, false))
                : 0,
            'questions' => $inProgress
                ? StudentQuestionResource::collection($this->quiz->questions)
                : null,
            'answers' => StudentAnswerResource::collection($this->whenLoaded('studentAnswers')),
        ];
    }
}
