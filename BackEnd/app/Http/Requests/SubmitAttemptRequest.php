<?php

namespace App\Http\Requests;

use App\Enums\AttemptStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SubmitAttemptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('submit', $this->route('attempt'));
    }

    public function rules(): array
    {
        $attempt = $this->route('attempt');
        $graceDeadline = $attempt->deadline_at
            ->copy()->addSeconds((int) config('attempts.submit_grace_seconds', 5));

        if ($attempt->status !== AttemptStatus::InProgress || now()->gt($graceDeadline)) {
            return [];
        }

        return [
            'answers' => ['sometimes', 'array'],
            'answers.*.question_id' => ['required', 'integer'],
            'answers.*.option_id' => ['present', 'nullable', 'integer'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $attempt = $this->route('attempt');
            $graceDeadline = $attempt->deadline_at
                ->copy()->addSeconds((int) config('attempts.submit_grace_seconds', 5));
            if ($attempt->status !== AttemptStatus::InProgress || now()->gt($graceDeadline)) {
                return;
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $answerRows = collect($this->input('answers', []));
            $questions = $attempt->quiz->questions()
                ->with('options')
                ->whereKey($answerRows->pluck('question_id')->unique())
                ->get()
                ->keyBy('id');

            foreach ($this->input('answers', []) as $index => $answer) {
                $question = $questions->get((int) $answer['question_id']);
                if (! $question) {
                    $validator->errors()->add("answers.$index.question_id", 'The question does not belong to this quiz.');
                    continue;
                }

                if ($answer['option_id'] !== null
                    && ! $question->options->contains('id', (int) $answer['option_id'])) {
                    $validator->errors()->add("answers.$index.option_id", 'The option does not belong to this question.');
                }
            }
        }];
    }
}
