<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Quiz;
use App\Models\User;

class QuizPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Teacher;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Teacher;
    }

    public function view(User $user, Quiz $quiz): bool
    {
        return $user->role === UserRole::Teacher && $quiz->teacher_id === $user->id;
    }

    public function update(User $user, Quiz $quiz): bool
    {
        return $this->view($user, $quiz);
    }

    public function delete(User $user, Quiz $quiz): bool
    {
        return $this->view($user, $quiz) && ! $quiz->attempts()->exists();
    }

    public function manageQuestions(User $user, Quiz $quiz): bool
    {
        return $this->view($user, $quiz) && ! $quiz->attempts()->exists();
    }
}
