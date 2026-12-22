<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentQuizDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'duration' => $this->duration,
            'question_count' => $this->questions_count,
            'max_attempts' => $this->max_attempts,
            'start_date' => $this->start_date?->toISOString(),
            'end_date' => $this->end_date?->toISOString(),
            'classes' => $this->whenLoaded('classrooms', fn () => $this->classrooms->map(fn ($classroom) => ['id' => $classroom->id, 'name' => $classroom->name])->values()),
        ];
    }
}
