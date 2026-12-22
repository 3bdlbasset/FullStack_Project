<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Teacher\QuestionController;
use App\Http\Controllers\Api\Teacher\QuizController;
use App\Http\Controllers\Api\Teacher\QuizResultsController;
use App\Http\Controllers\Api\Teacher\DashboardController as TeacherDashboardController;
use App\Http\Controllers\Api\Teacher\ResultsOverviewController;
use App\Http\Controllers\Api\Teacher\DuplicateQuizController;
use App\Http\Controllers\Api\Student\DashboardController as StudentDashboardController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\Student\AttemptController as StudentAttemptController;
use App\Http\Controllers\Api\Student\QuizController as StudentQuizController;
use App\Http\Controllers\Api\Teacher\ClassroomController as TeacherClassroomController;
use App\Http\Controllers\Api\Student\ClassroomController as StudentClassroomController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:5,1')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::patch('/me', [ProfileController::class, 'update']);
    Route::put('/me/password', [ProfileController::class, 'changePassword']);
});

Route::middleware(['auth:sanctum', 'role:teacher', 'throttle:api'])->group(function (): void {
    Route::get('/teacher/dashboard', TeacherDashboardController::class);
    Route::get('/teacher/results-overview', ResultsOverviewController::class);
    Route::get('/classrooms', [TeacherClassroomController::class, 'index']);
    Route::post('/classrooms', [TeacherClassroomController::class, 'store']);
    Route::get('/classrooms/{classroom}', [TeacherClassroomController::class, 'show']);
    Route::patch('/classrooms/{classroom}', [TeacherClassroomController::class, 'update']);
    Route::post('/classrooms/{classroom}/archive', [TeacherClassroomController::class, 'archive']);
    Route::post('/classrooms/{classroom}/unarchive', [TeacherClassroomController::class, 'unarchive']);
    Route::post('/classrooms/{classroom}/regenerate-code', [TeacherClassroomController::class, 'regenerateCode']);
    Route::get('/classrooms/{classroom}/students', [TeacherClassroomController::class, 'students']);
    Route::delete('/classrooms/{classroom}/students/{student}', [TeacherClassroomController::class, 'removeStudent']);
    Route::put('/classrooms/{classroom}/quizzes', [TeacherClassroomController::class, 'syncQuizzes']);
    Route::get('/classrooms/{classroom}/quizzes', [TeacherClassroomController::class, 'assignedQuizzes']);
    Route::apiResource('quizzes', QuizController::class)->except(['create', 'edit']);
    Route::post('/quizzes/{quiz}/duplicate', DuplicateQuizController::class);
    Route::get('/quizzes/{quiz}/attempts/export', [QuizResultsController::class, 'export']);
    Route::get('/quizzes/{quiz}/attempts', [QuizResultsController::class, 'index']);
    Route::get('/quizzes/{quiz}/attempts/{attempt}', [QuizResultsController::class, 'show']);
    Route::get('/quizzes/{quiz}/stats', [QuizResultsController::class, 'stats']);
    Route::post('/quizzes/{quiz}/publish', [QuizController::class, 'publish']);
    Route::post('/quizzes/{quiz}/unpublish', [QuizController::class, 'unpublish']);
    Route::post('/quizzes/{quiz}/questions', [QuestionController::class, 'store']);
    Route::put('/questions/{question}', [QuestionController::class, 'update']);
    Route::patch('/questions/{question}', [QuestionController::class, 'update']);
    Route::delete('/questions/{question}', [QuestionController::class, 'destroy']);
});

Route::prefix('student')->middleware(['auth:sanctum', 'role:student', 'throttle:api'])->group(function (): void {
    Route::get('/dashboard', StudentDashboardController::class);
    Route::post('/classes/join', [StudentClassroomController::class, 'join'])->middleware('throttle:10,1');
    Route::get('/classes', [StudentClassroomController::class, 'index']);
    Route::delete('/classes/{classroom}', [StudentClassroomController::class, 'leave']);
    Route::get('/quizzes', [StudentQuizController::class, 'index']);
    Route::get('/quizzes/{quiz}', [StudentQuizController::class, 'show']);
    Route::post('/quizzes/{quiz}/attempts', [StudentAttemptController::class, 'start']);
    Route::get('/attempts', [StudentAttemptController::class, 'index']);
    Route::get('/attempts/{attempt}', [StudentAttemptController::class, 'show']);
    Route::post('/attempts/{attempt}/submit', [StudentAttemptController::class, 'submit']);
    Route::get('/attempts/{attempt}/result', [StudentAttemptController::class, 'result']);
});

Route::prefix('student')->middleware(['auth:sanctum', 'role:student', 'throttle:120,1'])->group(function (): void {
    Route::put('/attempts/{attempt}/answers', [StudentAttemptController::class, 'saveAnswer']);
});
