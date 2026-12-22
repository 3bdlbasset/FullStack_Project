<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use App\Enums\AttemptStatus;

class SaveAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('answer', $this->route('attempt'));
    }

    public function rules(): array
    {
        $attempt = $this->route('attempt');
        if ($attempt->status !== AttemptStatus::InProgress || $attempt->deadline_at->lt(now())) {
            return [];
        }

        return [
            'question_id' => [
                'required', 'integer',
                Rule::exists('questions', 'id')->where('quiz_id', $attempt->quiz_id),
            ],
            'option_id' => [
                'present', 'nullable', 'integer',
                Rule::exists('options', 'id')->where('question_id', $this->input('question_id')),
            ],
        ];
    }
}
