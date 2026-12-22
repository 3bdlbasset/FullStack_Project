<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Classroom;
use App\Models\User;

class ClassroomPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Teacher;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Teacher;
    }

    public function view(User $user, Classroom $classroom): bool
    {
        return $user->role === UserRole::Teacher && (int) $classroom->teacher_id === (int) $user->id;
    }

    public function update(User $user, Classroom $classroom): bool
    {
        return $this->view($user, $classroom);
    }
}
