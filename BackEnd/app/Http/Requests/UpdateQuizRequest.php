<?php

namespace App\Http\Requests;

use App\Models\Quiz;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Illuminate\Validation\Rule;

class UpdateQuizRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('quiz'));
    }

    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'duration' => ['sometimes', 'required', 'integer', 'min:1', 'max:600'],
            'start_date' => ['sometimes', 'nullable', 'date'],
            'end_date' => ['sometimes', 'nullable', 'date'],
            'max_attempts' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'show_corrections' => ['sometimes', 'boolean'],
            'visibility' => ['sometimes', Rule::in(['all_students', 'classes_only'])],
            'classroom_ids' => ['sometimes', 'array'],
            'classroom_ids.*' => ['integer', 'distinct', Rule::exists('classrooms', 'id')->where('teacher_id', $this->user()->id)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('start_date') || $validator->errors()->has('end_date')) {
                return;
            }

            $quiz = $this->route('quiz');
            $start = $this->input('start_date', $quiz->start_date?->toISOString());
            $end = $this->input('end_date', $quiz->end_date?->toISOString());
            if ($start && $end && strtotime($end) <= strtotime($start)) {
                $validator->errors()->add('end_date', 'The end date must be after the start date.');
            }
        }];
    }
}
