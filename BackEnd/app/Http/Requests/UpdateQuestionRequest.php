<?php

namespace App\Http\Requests;

use App\Models\Question;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $question = $this->route('question');

        if (! $question instanceof Question || ! $this->user()->can('view', $question->quiz)) {
            return false;
        }

        if ($question->quiz->attempts()->exists()) {
            throw new HttpResponseException(response()->json([
                'message' => 'Questions cannot be changed after a quiz has attempts.',
            ], 409));
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'question_text' => ['sometimes', 'required', 'string'],
            'points' => ['sometimes', 'numeric', 'gt:0'],
            'options' => ['sometimes', 'required', 'array', 'min:2', 'max:4'],
            'options.*.option_text' => ['required_with:options', 'string', 'max:500'],
            'options.*.is_correct' => ['required_with:options', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->has('options')) {
                return;
            }

            $options = $this->input('options');
            if (! is_array($options) || count($options) < 2 || count($options) > 4) {
                return;
            }

            $correctCount = collect($options)->filter(
                fn ($option) => is_array($option) && filter_var($option['is_correct'] ?? false, FILTER_VALIDATE_BOOLEAN)
            )->count();

            if ($correctCount !== 1) {
                $validator->errors()->add('options', 'Exactly one option must be marked as correct.');
            }
        }];
    }
}
