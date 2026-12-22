<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Attempt;
use App\Models\User;

class AttemptPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Student;
    }

    public function view(User $user, Attempt $attempt): bool
    {
        return $user->role === UserRole::Student && $attempt->student_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Student;
    }

    public function answer(User $user, Attempt $attempt): bool
    {
        return $this->view($user, $attempt);
    }

    public function submit(User $user, Attempt $attempt): bool
    {
        return $this->view($user, $attempt);
    }

    public function result(User $user, Attempt $attempt): bool
    {
        return $this->view($user, $attempt);
    }
}
