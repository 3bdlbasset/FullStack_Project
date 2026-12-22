<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuizResource extends JsonResource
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
            'status' => $this->status->value,
            'show_corrections' => $this->show_corrections,
            'visibility' => $this->visibility?->value ?? 'all_students',
            'classroom_ids' => $this->whenLoaded('classrooms', fn () => $this->classrooms->pluck('id')->map(fn ($id) => (int) $id)->values()),
            'questions_count' => $this->whenCounted('questions'),
            'attempts_count' => $this->whenCounted('attempts'),
            'questions' => QuestionResource::collection($this->whenLoaded('questions')),
        ];
    }
}
