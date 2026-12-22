<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            'role' => ['required', new Enum(UserRole::class)],
            'invite_code' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('role') !== UserRole::Teacher->value) {
                return;
            }

            $configuredCode = (string) config('registration.teacher_invite_code', '');
            if ($configuredCode === '') {
                $validator->errors()->add('invite_code', 'Teacher self-registration is disabled. Contact an administrator for an account.');

                return;
            }

            $providedCode = $this->input('invite_code');
            if (! is_string($providedCode) || ! hash_equals($configuredCode, $providedCode)) {
                $validator->errors()->add('invite_code', 'The invitation code is invalid.');
            }
        });
    }
}
