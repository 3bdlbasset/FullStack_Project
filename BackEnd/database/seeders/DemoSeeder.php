<?php

namespace Database\Seeders;

use App\Enums\AttemptStatus;
use App\Enums\QuizStatus;
use App\Enums\QuizVisibility;
use App\Enums\UserRole;
use App\Models\Attempt;
use App\Models\Classroom;
use App\Models\Option;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\StudentAnswer;
use App\Models\User;
use App\Services\AttemptGrader;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    private const TEACHER_PASSWORD = 'DemoTeacher123!';

    private const STUDENT_PASSWORD = 'DemoStudent123!';

    public function run(): void
    {
        if (app()->environment('production') && ! (bool) $this->command?->option('force')) {
            $this->command?->error('DemoSeeder is disabled in production. Pass --force only if you explicitly intend to seed demo data.');

            return;
        }

        $teacher = User::updateOrCreate(
            ['email' => 'teacher@qcm.test'],
            ['name' => 'Demo Teacher', 'password' => self::TEACHER_PASSWORD],
        );
        $teacher->forceFill(['role' => UserRole::Teacher])->save();

        $students = collect(range(1, 5))->map(function (int $number): User {
            $student = User::updateOrCreate(
                ['email' => "student{$number}@qcm.test"],
                ['name' => "Demo Student {$number}", 'password' => self::STUDENT_PASSWORD],
            );
            $student->forceFill(['role' => UserRole::Student])->save();

            return $student;
        });

        $quizSpecs = [
            ['title' => 'Demo: Foundations of Evaluation', 'count' => 8, 'status' => QuizStatus::Published, 'show_corrections' => true],
            ['title' => 'Demo: Applied Knowledge Check', 'count' => 5, 'status' => QuizStatus::Published, 'show_corrections' => false],
            ['title' => 'Demo: Draft Assessment', 'count' => 3, 'status' => QuizStatus::Draft, 'show_corrections' => true],
        ];
        $grader = app(AttemptGrader::class);

        foreach ($quizSpecs as $quizIndex => $spec) {
            $quiz = Quiz::updateOrCreate(
                ['teacher_id' => $teacher->id, 'title' => $spec['title']],
                [
                    'description' => 'Seeded sample content for a complete local walkthrough.',
                    'duration' => 30,
                    'start_date' => null,
                    'end_date' => $quizIndex === 0 ? now()->addDays(5) : null,
                    'max_attempts' => 2,
                    'status' => $spec['status'],
                    'visibility' => $quizIndex < 2 ? QuizVisibility::ClassesOnly : QuizVisibility::AllStudents,
                    'show_corrections' => $spec['show_corrections'],
                ],
            );

            $questions = collect(range(1, $spec['count']))->map(function (int $number) use ($quiz, $quizIndex): Question {
                $question = Question::updateOrCreate(
                    ['quiz_id' => $quiz->id, 'question_text' => "Demo question {$number} for {$quiz->title}"],
                    ['points' => $number % 3 === 0 ? 2 : 1],
                );
                $optionCount = 2 + ($number % 3);
                $correctIndex = ($number + $quizIndex) % $optionCount;

                foreach (range(0, $optionCount - 1) as $optionIndex) {
                    Option::updateOrCreate(
                        ['question_id' => $question->id, 'option_text' => 'Option '.chr(65 + $optionIndex)],
                        ['is_correct' => $optionIndex === $correctIndex],
                    );
                }

                return $question->load('options');
            });

            if ($spec['status'] !== QuizStatus::Published) {
                continue;
            }

            foreach ($students as $studentIndex => $student) {
                if ($quizIndex === 1 && $studentIndex >= 3) {
                    continue;
                }

                $startedAt = now()->subDays(8 - $studentIndex)->subHours($quizIndex)->startOfHour();
                $attempt = Attempt::updateOrCreate(
                    ['quiz_id' => $quiz->id, 'student_id' => $student->id],
                    [
                        'started_at' => $startedAt,
                        'deadline_at' => $startedAt->copy()->addMinutes(30),
                        'submitted_at' => $startedAt->copy()->addMinutes(12 + $studentIndex),
                        'status' => ($studentIndex + $quizIndex) % 3 === 0 ? AttemptStatus::Expired : AttemptStatus::Submitted,
                        'score' => 0,
                    ],
                );

                foreach ($questions as $questionIndex => $question) {
                    $correct = ($questionIndex + $studentIndex + $quizIndex) % 3 !== 0;
                    $option = $correct
                        ? $question->options->firstWhere('is_correct', true)
                        : $question->options->firstWhere('is_correct', false);
                    StudentAnswer::updateOrCreate(
                        ['attempt_id' => $attempt->id, 'question_id' => $question->id],
                        ['option_id' => $option->id],
                    );
                }

                $attempt->forceFill(['score' => $grader->score($attempt)])->save();
            }
        }

        $classes = [
            Classroom::updateOrCreate(
                ['teacher_id' => $teacher->id, 'name' => 'Demo: Biology Group'],
                ['description' => 'A sample class with students and an assigned quiz.', 'join_code' => 'QCMCLASS'],
            ),
            Classroom::updateOrCreate(
                ['teacher_id' => $teacher->id, 'name' => 'Demo: Chemistry Group'],
                ['description' => 'A second sample class for comparing access.', 'join_code' => 'QCMCHEM2'],
            ),
        ];
        foreach ([0, 1, 2] as $index) {
            $classes[0]->students()->syncWithoutDetaching([$students[$index]->id => ['joined_at' => now()]]);
        }
        foreach ([2, 3, 4] as $index) {
            $classes[1]->students()->syncWithoutDetaching([$students[$index]->id => ['joined_at' => now()]]);
        }
        $demoQuizzes = Quiz::query()->where('teacher_id', $teacher->id)->whereIn('title', [
            'Demo: Foundations of Evaluation', 'Demo: Applied Knowledge Check',
        ])->get()->keyBy('title');
        $classes[0]->quizzes()->syncWithoutDetaching([$demoQuizzes['Demo: Foundations of Evaluation']->id => ['assigned_at' => now()]]);
        $classes[1]->quizzes()->syncWithoutDetaching([$demoQuizzes['Demo: Applied Knowledge Check']->id => ['assigned_at' => now()]]);

        // Leave one live attempt and one upcoming deadline so both dashboards
        // have useful resume and closing-soon content in a fresh demo database.
        $resumeQuiz = Quiz::where('teacher_id', $teacher->id)
            ->where('title', 'Demo: Foundations of Evaluation')->first();
        $resumeStudent = $students->first();
        if ($resumeQuiz && $resumeStudent) {
            Attempt::updateOrCreate(
                ['quiz_id' => $resumeQuiz->id, 'student_id' => $resumeStudent->id, 'status' => AttemptStatus::InProgress->value],
                ['started_at' => now()->subMinutes(5), 'deadline_at' => now()->addMinutes(25), 'submitted_at' => null, 'score' => null],
            );
        }

        $this->command?->info('Demo accounts are ready:');
        $this->command?->line('Teacher: teacher@qcm.test / '.self::TEACHER_PASSWORD);
        $students->each(fn (User $student) => $this->command?->line("Student: {$student->email} / ".self::STUDENT_PASSWORD));
    }
}
