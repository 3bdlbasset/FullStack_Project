<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class MakeTeacher extends Command
{
    protected $signature = 'user:make-teacher {name} {email}';

    protected $description = 'Create a teacher account with a privately entered password';

    public function handle(): int
    {
        $attributes = [
            'name' => $this->argument('name'),
            'email' => $this->argument('email'),
            'password' => $this->secret('Password'),
        ];
        $attributes['password_confirmation'] = $this->secret('Confirm password');

        $validator = Validator::make($attributes, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = new User(collect($validator->validated())->only(['name', 'email', 'password'])->all());
        $user->role = UserRole::Teacher;
        $user->save();

        $this->info("Teacher account created: {$user->email}");

        return self::SUCCESS;
    }
}
