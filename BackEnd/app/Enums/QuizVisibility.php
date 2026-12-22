<?php

namespace App\Enums;

enum QuizVisibility: string
{
    case AllStudents = 'all_students';
    case ClassesOnly = 'classes_only';
}
