<?php

namespace App\Console\Commands;

use App\Enums\AttemptStatus;
use App\Enums\QuizStatus;
use App\Enums\QuizVisibility;
use App\Enums\UserRole;
use App\Models\Attempt;
use App\Models\Classroom;
use App\Models\Option;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use App\Services\AttemptGrader;
use App\Services\JoinCodeGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;

class DemoPopulateCommand extends Command
{
    protected $signature = 'demo:populate {--teachers=8} {--students=120} {--quizzes-per-teacher=5} {--weeks=10} {--seed=2026} {--force}';
    protected $description = 'Generate a realistic, marked demo dataset without touching non-demo users.';

    private const PASSWORD = 'Demo1234';
    private const DOMAIN = '@demo.qcm.test';
    private const FIRST_NAMES = ['Youssef', 'Fatima Zahra', 'Mehdi', 'Salma', 'Ayoub', 'Imane', 'Hamza', 'Khadija', 'Anas', 'Hiba', 'Omar', 'Sara', 'Reda', 'Meryem', 'Nadia', 'Amine', 'Lina', 'Ilyas', 'Nour', 'Bilal'];
    private const MALE_NAMES = ['Youssef', 'Mehdi', 'Ayoub', 'Hamza', 'Anas', 'Omar', 'Reda', 'Amine', 'Ilyas', 'Bilal'];
    private const FEMALE_NAMES = ['Fatima Zahra', 'Salma', 'Imane', 'Khadija', 'Hiba', 'Sara', 'Meryem', 'Nadia', 'Lina', 'Nour'];
    private const LAST_NAMES = ['El Idrissi', 'Benali', 'Alaoui', 'Tazi', 'Bennani', 'Chraibi', 'Amrani', 'El Fassi', 'Berrada', 'Lahlou', 'Ouazzani', 'Mansouri', 'Fadili', 'Rami', 'Kabbaj'];
    private const SPECIALTIES = ['php', 'laravel', 'sql', 'javascript', 'react', 'html_css', 'git', 'rest_http', 'networking', 'algorithms'];
    private int $baseSeed = 2026;

    public function handle(AttemptGrader $grader, JoinCodeGenerator $codes): int
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('Refusing to populate demo data in production. Pass --force only for an explicitly approved demo environment.');
            return self::FAILURE;
        }
        if (app()->environment('production')) $this->warn('Production override enabled: demo accounts and demo-owned records will be created.');

        $teachersCount = (int) $this->option('teachers');
        $studentsCount = (int) $this->option('students');
        $quizzesPerTeacher = (int) $this->option('quizzes-per-teacher');
        $weeks = (int) $this->option('weeks');
        $seed = (int) $this->option('seed');
        if (min($teachersCount, $studentsCount, $quizzesPerTeacher, $weeks) < 1) {
            throw new InvalidArgumentException('teachers, students, quizzes-per-teacher, and weeks must each be at least 1.');
        }
        $this->baseSeed = $seed;
        mt_srand($seed); srand($seed); fake()->seed($seed);
        $bank = require database_path('seeders/data/question_bank.php');
        $hasClasses = Schema::hasTable('classrooms') && Schema::hasTable('classroom_student')
            && Schema::hasTable('classroom_quiz') && Schema::hasColumn('quizzes', 'visibility');
        if (! $hasClasses) $this->warn('Classroom schema is not available; generating all-student quizzes and skipping classes.');

        $passwordHash = Hash::make(self::PASSWORD);
        mt_srand($seed + 1000003); srand($seed + 1000003);
        $teachers = $this->makeUsers($teachersCount, true, $passwordHash, $bank);
        mt_srand($seed + 2000003); srand($seed + 2000003);
        $students = $this->makeUsers($studentsCount, false, $passwordHash, $bank);
        $abilities = $this->studentAbilities($students);
        $engagement = $this->studentEngagement($students, $quizzesPerTeacher * $teachersCount);
        $this->info('Generating demo users, classes, quizzes, questions, attempts, and answers…');
        $bar = $this->output->createProgressBar($teachersCount * (1 + $quizzesPerTeacher));
        $bar->start();

        $classesByTeacher = [];
        $memberships = [];
        if ($hasClasses) {
            [$classesByTeacher, $memberships] = $this->makeClasses($teachers, $students, $codes);
        }

        $openQuizzes = [];
        foreach ($teachers as $teacherIndex => $teacher) {
            $specialty = self::SPECIALTIES[$teacherIndex % count(self::SPECIALTIES)];
            $topic = $bank[$specialty] ?? $bank['php'];
            for ($localIndex = 0; $localIndex < $quizzesPerTeacher; $localIndex++) {
                // Keep each teacher's sequence stable when the requested counts grow.
                $quizIndex = $teacherIndex * 5 + $localIndex;
                mt_srand($seed + ($quizIndex * 7919)); srand($seed + ($quizIndex * 7919));
                [$status, $startDate, $endDate] = $this->quizWindow($quizIndex);
                $visibility = $hasClasses && $status === QuizStatus::Published && $quizIndex % 3 !== 0
                    ? QuizVisibility::ClassesOnly : QuizVisibility::AllStudents;
                $title = $topic['title'].($localIndex === 0 ? ': Core Skills' : ': Practice Set '.($localIndex + 1));
                [$quiz, $questionData] = DB::transaction(function () use (
                    $teacher, $topic, $status, $startDate, $endDate, $visibility, $title, $quizIndex,
                    $hasClasses, $classesByTeacher, $students, $abilities, $engagement, $memberships, $weeks, $grader,
                ): array {
                    $quizValues = [
                        'description' => $topic['description'], 'duration' => mt_rand(10, 60),
                        'start_date' => $startDate, 'end_date' => $endDate,
                        'max_attempts' => mt_rand(1, 3), 'status' => $status,
                        'show_corrections' => mt_rand(1, 10) > 2,
                    ];
                    if ($hasClasses) $quizValues['visibility'] = $visibility;
                    $quiz = Quiz::firstOrCreate(['teacher_id' => $teacher->id, 'title' => $title], $quizValues);
                    $status = $quiz->status;
                    $visibility = $hasClasses ? $quiz->visibility : QuizVisibility::AllStudents;
                    $questionData = $this->makeQuestions($quiz, $topic, $status, $quizIndex);
                    $allowedClasses = $visibility === QuizVisibility::ClassesOnly ? ($classesByTeacher[$teacher->id] ?? []) : [];
                    if ($hasClasses) {
                        foreach ($allowedClasses as $classId) {
                            DB::table('classroom_quiz')->insertOrIgnore([
                                'classroom_id' => $classId, 'quiz_id' => $quiz->id, 'assigned_at' => now(),
                            ]);
                        }
                    }
                    if ($status === QuizStatus::Published) {
                        $this->makeHistoricalAttempts($quiz, $questionData, $students, $abilities, $engagement,
                            $memberships, $allowedClasses, $visibility, $weeks, $grader, $quizIndex);
                    }
                    return [$quiz, $questionData];
                });
                $visibility = $hasClasses ? $quiz->visibility : QuizVisibility::AllStudents;
                $allowedClassIds = $visibility === QuizVisibility::ClassesOnly
                    ? ($classesByTeacher[$teacher->id] ?? []) : [];
                if ($quiz->status === QuizStatus::Published && (! $quiz->end_date || $quiz->end_date->isFuture())
                    && (! $quiz->start_date || ! $quiz->start_date->isFuture())) {
                    $openQuizzes[] = [$quiz, $questionData, $allowedClassIds, $visibility];
                }
                $bar->advance();
            }

            $bar->advance();
        }

        $this->makeResumeAttempts($openQuizzes, $students, $abilities, $memberships);
        $bar->finish(); $this->newLine(2);
        $this->printSummary();
        $this->newLine();
        $this->info('Shared demo password: '.self::PASSWORD);
        $this->line('Teacher examples: '.$teachers->take(3)->pluck('email')->implode(', '));
        $this->line('Student examples: '.$students->take(5)->pluck('email')->implode(', '));
        return self::SUCCESS;
    }

    private function makeUsers(int $count, bool $teachers, string $passwordHash, array $bank): \Illuminate\Support\Collection
    {
        $users = collect();
        for ($index = 0; $index < $count; $index++) {
            $female = ! $teachers && $index % 2 === 0;
            $first = $teachers ? self::FIRST_NAMES[$index % count(self::FIRST_NAMES)] : ($female
                ? self::FEMALE_NAMES[mt_rand(0, count(self::FEMALE_NAMES) - 1)]
                : self::MALE_NAMES[mt_rand(0, count(self::MALE_NAMES) - 1)]);
            $last = self::LAST_NAMES[mt_rand(0, count(self::LAST_NAMES) - 1)];
            $name = $first.' '.$last;
            $base = Str::slug(Str::ascii($first.'.'.$last), '.');
            $email = $base.self::DOMAIN;
            $expectedRole = $teachers ? UserRole::Teacher : UserRole::Student;
            $suffix = 2;
            while (true) {
                $sameRun = $users->contains(fn (User $existingUser) => $existingUser->email === $email);
                $existing = User::where('email', $email)->first();
                if (! $sameRun && (! $existing || $existing->role === $expectedRole)) break;
                $email = $base.$suffix.self::DOMAIN;
                $suffix++;
            }
            $teacher = User::updateOrCreate(['email' => $email], ['name' => $name, 'password' => $passwordHash]);
            $teacher->forceFill(['role' => $expectedRole])->save();
            $users->push($teacher);
        }
        return $users;
    }

    private function studentAbilities($students): array
    {
        $values = [];
        foreach ($students as $student) {
            $base = mt_rand(0, 1000) / 1000;
            $values[$student->id] = max(0.35, min(0.95, ($base + mt_rand(0, 1000) / 1000) / 2));
        }
        return $values;
    }

    private function studentEngagement($students, int $quizCount): array
    {
        $engagement = [];
        foreach ($students as $student) {
            $roll = mt_rand(1, 100);
            $engagement[$student->id] = $roll <= 15 ? 0 : ($roll <= 75 ? mt_rand(2, min(5, max(2, $quizCount))) : mt_rand(5, min(12, max(5, $quizCount))));
        }
        return $engagement;
    }

    private function makeClasses($teachers, $students, JoinCodeGenerator $codes): array
    {
        $classesByTeacher = []; $memberships = [];
        $classes = [];
        foreach ($teachers as $teacherIndex => $teacher) {
            $specialty = self::SPECIALTIES[$teacherIndex % count(self::SPECIALTIES)];
            $label = strtoupper(substr($specialty, 0, 3));
            $name = $label.'101 Web Development G'.($teacherIndex + 1);
            $class = Classroom::firstOrCreate(
                ['teacher_id' => $teacher->id, 'name' => $name],
                ['description' => 'A mixed-ability demo cohort for '.$specialty.' assessments.', 'join_code' => $codes->generate()],
            );
            $classesByTeacher[$teacher->id] = [$class->id];
            $classes[] = $class;
        }
        // Count existing memberships before enrolling anyone in another class.
        $classIds = array_map(fn (Classroom $class) => $class->id, $classes);
        foreach (DB::table('classroom_student')->whereIn('classroom_id', $classIds)->get() as $membership) {
            $memberships[$membership->student_id][] = $membership->classroom_id;
        }
        foreach ($classes as $class) {
            $already = $class->students()->pluck('users.id')->all();
            $wanted = min(35, max(count($already), min(35, max(15, (int) ceil(count($students) * 0.2)))));
            $studentOrder = $students->all(); shuffle($studentOrder);
            $pool = collect($studentOrder)->filter(fn (User $student) => ! in_array($student->id, $already, true)
                && count($memberships[$student->id] ?? []) < 2)->take(max(0, $wanted - count($already)));
            foreach ($pool as $student) {
                $class->students()->syncWithoutDetaching([$student->id => ['joined_at' => now()]]);
                $memberships[$student->id][] = $class->id;
            }
        }
        return [$classesByTeacher, $memberships];
    }

    private function quizWindow(int $index): array
    {
        $now = now(); $bucket = $index % 10;
        if ($bucket < 7) {
            $window = $index % 4;
            return match ($window) {
                0 => [QuizStatus::Published, null, null],
                1 => [QuizStatus::Published, $now->copy()->subDays(mt_rand(1, 20)), $now->copy()->addDays(mt_rand(10, 35))],
                2 => [QuizStatus::Published, $now->copy()->addDays(mt_rand(2, 9)), $now->copy()->addDays(mt_rand(12, 25))],
                default => [QuizStatus::Published, $now->copy()->subDays(20), $now->copy()->addDays(2)],
            };
        }
        if ($bucket < 9) return [QuizStatus::Draft, null, null];
        return [QuizStatus::Published, $now->copy()->subDays(mt_rand(20, 60)), $now->copy()->subDays(mt_rand(1, 7))];
    }

    private function makeQuestions(Quiz $quiz, array $topic, QuizStatus $status, int $seed): array
    {
        if (! $quiz->wasRecentlyCreated) {
            $questions = $quiz->questions()->get()->keyBy('id');
            $options = Option::query()->whereIn('question_id', $questions->keys())->get()->groupBy('question_id');
            $difficulty = $questions->mapWithKeys(fn ($question) => [$question->id => $this->questionDifficulty($question->question_text)])->all();
            return compact('questions', 'options', 'difficulty');
        }
        mt_srand($this->baseSeed + ($seed * 7919)); srand($this->baseSeed + ($seed * 7919));
        $bankQuestions = $topic['questions'];
        $count = $status === QuizStatus::Draft && $seed % 2 === 0 ? mt_rand(0, 5) : mt_rand(8, 15);
        $count = min($count, count($bankQuestions));
        $sampleOrder = $bankQuestions;
        shuffle($sampleOrder);
        $samples = collect($sampleOrder)->take($count)->values();
        $questionIds = []; $difficulty = []; $optionRows = [];
        foreach ($samples as $number => $item) {
            $question = Question::updateOrCreate(
                ['quiz_id' => $quiz->id, 'question_text' => $item['text']],
                ['points' => mt_rand(1, 8) === 1 ? 2 : 1],
            );
            $questionIds[] = $question->id;
            $difficulty[$question->id] = $this->questionDifficulty($question->question_text);
            $optionOrder = $item['options']; shuffle($optionOrder);
            $ordered = collect($optionOrder)->values();
            $correctText = $item['options'][$item['correct']];
            foreach ($ordered as $position => $text) {
                $optionRows[] = [
                    'question_id' => $question->id, 'option_text' => $text,
                    'is_correct' => $text === $correctText, 'created_at' => now(), 'updated_at' => now(),
                ];
            }
        }
        $existingOptions = DB::table('options')->whereIn('question_id', $questionIds)->get(['question_id', 'option_text'])
            ->mapWithKeys(fn ($option) => [$option->question_id.'|'.$option->option_text => true])->all();
        $missingOptions = array_values(array_filter($optionRows, fn ($option) => ! isset($existingOptions[$option['question_id'].'|'.$option['option_text']])));
        foreach (array_chunk($missingOptions, 500) as $chunk) DB::table('options')->insertOrIgnore($chunk);
        $options = Option::query()->whereIn('question_id', $questionIds)->get()->groupBy('question_id');
        $questionRows = Question::query()->whereIn('id', $questionIds)->get()->keyBy('id');
        return ['questions' => $questionRows, 'options' => $options, 'difficulty' => $difficulty];
    }

    private function questionDifficulty(string $text): float
    {
        return (100 + (crc32($text) % 351)) / 1000;
    }

    private function makeHistoricalAttempts(Quiz $quiz, array $questionData, $students, array $abilities, array $engagement,
        array $memberships, array $allowedClassIds, QuizVisibility $visibility, int $weeks, AttemptGrader $grader, int $quizIndex): void
    {
        $now = now(); $attemptPlans = [];
        $studentsWithAttempts = Attempt::where('quiz_id', $quiz->id)->pluck('student_id')->map(fn ($id) => (int) $id)->all();
        foreach ($students as $studentIndex => $student) {
            $engagementLevel = $engagement[$student->id] ?? 0;
            if ($engagementLevel <= 0) continue;
            if ($visibility === QuizVisibility::ClassesOnly && ! array_intersect($allowedClassIds, $memberships[$student->id] ?? [])) continue;
            if (in_array((int) $student->id, $studentsWithAttempts, true)) continue;
            if ($quiz->start_date?->isFuture()) continue;
            mt_srand($this->baseSeed + ($quizIndex * 7919) + ($studentIndex * 104729));
            srand($this->baseSeed + ($quizIndex * 7919) + ($studentIndex * 104729));
            if (mt_rand(1, 100) > min(92, 10 + ($engagementLevel * 8))) continue;
            $previousEnded = null;
            $actual = 1;
            if ($quiz->max_attempts > 1 && $engagementLevel >= 5 && mt_rand(1, 100) <= 22) $actual = 2;
            if ($quiz->max_attempts > 2 && $engagementLevel >= 8 && mt_rand(1, 100) <= 10) $actual = 3;
            for ($attemptNumber = 1; $attemptNumber <= $actual; $attemptNumber++) {
                [$startedAt, $deadline] = $this->attemptWindow($quiz, $weeks, $now, $attemptNumber);
                if (! $startedAt || ! $deadline->gt($startedAt)) continue;
                if ($previousEnded && $startedAt->lte($previousEnded)) {
                    $startedAt = $previousEnded->copy()->addMinute();
                    $deadline = $startedAt->copy()->addMinutes($quiz->duration);
                    if ($quiz->end_date && $quiz->end_date->lt($deadline)) $deadline = $quiz->end_date->copy();
                    if (! $deadline->gt($startedAt) || $deadline->gt($now)) continue;
                }
                $expired = mt_rand(1, 100) <= 18;
                $submittedAt = $expired ? null : $startedAt->copy()->addSeconds(mt_rand(30, max(30, (int) $startedAt->diffInSeconds($deadline) - 5)));
                $previousEnded = $submittedAt ?? $deadline;
                $attemptPlans[] = [
                    'quiz_id' => $quiz->id, 'student_id' => $student->id, 'started_at' => $startedAt,
                    'deadline_at' => $deadline, 'submitted_at' => $submittedAt,
                    'score' => null, 'status' => $expired ? AttemptStatus::Expired->value : AttemptStatus::Submitted->value,
                    'created_at' => $startedAt, 'updated_at' => $submittedAt ?? $deadline,
                    'ability' => $abilities[$student->id], 'attempt_number' => $attemptNumber,
                ];
            }
        }

        if ($attemptPlans === []) return;
        DB::transaction(function () use ($attemptPlans, $questionData, $grader): void {
            $attemptRows = array_map(fn ($plan) => collect($plan)->except(['ability', 'attempt_number'])->all(), $attemptPlans);
            foreach (array_chunk($attemptRows, 500) as $chunk) DB::table('attempts')->insert($chunk);
            $startTimes = array_map(fn ($row) => $row['started_at']->format('Y-m-d H:i:s'), $attemptRows);
            $attempts = Attempt::query()->where('quiz_id', $attemptRows[0]['quiz_id'])->whereIn('started_at', array_unique($startTimes))
                ->whereIn('student_id', array_unique(array_column($attemptRows, 'student_id')))->get();
            $attemptMap = $attempts->keyBy(fn (Attempt $attempt) => $attempt->student_id.'|'.$attempt->started_at->format('Y-m-d H:i:s'));
            $answers = [];
            foreach ($attemptPlans as $plan) {
                $attempt = $attemptMap->get($plan['student_id'].'|'.$plan['started_at']->format('Y-m-d H:i:s'));
                if (! $attempt) continue;
                foreach ($questionData['questions'] as $question) {
                    if (mt_rand(1, 100) <= ($plan['status'] === AttemptStatus::Expired->value ? 32 : 9)) continue;
                    $options = $questionData['options']->get($question->id, collect());
                    $correct = $options->firstWhere('is_correct', true);
                    $wrong = $options->where('is_correct', false)->values();
                    if (! $correct || $wrong->isEmpty()) continue;
                    $probability = max(0.12, min(0.96, $plan['ability'] + 0.30 - $questionData['difficulty'][$question->id] + (($plan['attempt_number'] - 1) * 0.08)));
                    $choice = mt_rand(1, 1000) / 1000 <= $probability ? $correct : $wrong->get(mt_rand(0, $wrong->count() - 1));
                    $answers[] = [
                        'attempt_id' => $attempt->id, 'question_id' => $question->id, 'option_id' => $choice->id,
                        'created_at' => $plan['started_at'], 'updated_at' => $plan['started_at'],
                    ];
                }
            }
            foreach (array_chunk($answers, 500) as $chunk) DB::table('student_answers')->insertOrIgnore($chunk);
            foreach ($attempts as $attempt) {
                if ($attempt->status === AttemptStatus::InProgress) continue;
                $score = $grader->score($attempt);
                DB::table('attempts')->where('id', $attempt->id)->update(['score' => $score, 'updated_at' => $attempt->updated_at]);
            }
        });
    }

    private function attemptWindow(Quiz $quiz, int $weeks, $now, int $attemptNumber): array
    {
        $earliest = $now->copy()->subWeeks($weeks);
        if ($quiz->start_date && $quiz->start_date->gt($earliest)) $earliest = $quiz->start_date->copy();
        $latest = $now->copy();
        if ($quiz->end_date && $quiz->end_date->lt($latest)) $latest = $quiz->end_date->copy();
        $latest = $latest->subMinutes($quiz->duration);
        if ($earliest->gte($latest)) return [null, null];
        $range = max(1, (int) $earliest->diffInSeconds($latest));
        $startedAt = $earliest->copy()->addSeconds(mt_rand(0, $range));
        if ($attemptNumber > 1) $startedAt->addDays(mt_rand(1, max(1, min(7, $weeks * 7))));
        if ($startedAt->gt($latest)) $startedAt = $latest->copy();
        $deadline = $startedAt->copy()->addMinutes($quiz->duration);
        if ($quiz->end_date && $quiz->end_date->lt($deadline)) $deadline = $quiz->end_date->copy();
        return [$startedAt, $deadline];
    }

    private function makeResumeAttempts(array $openQuizzes, $students, array $abilities, array $memberships): void
    {
        mt_srand($this->baseSeed + 989983); srand($this->baseSeed + 989983);
        $plans = [];
        $resumeStudentIds = Attempt::whereIn('student_id', $students->pluck('id'))
            ->where('status', AttemptStatus::InProgress->value)->where('deadline_at', '>', now())
            ->pluck('student_id')->unique()->values()->all();
        $existingResumes = count($resumeStudentIds);
        $resumeTarget = max(0, 4 - $existingResumes);
        if ($resumeTarget === 0) return;
        foreach ($openQuizzes as [$quiz, $questionData, $classIds, $visibility]) {
            $studentOrder = $students->all(); shuffle($studentOrder);
            foreach ($studentOrder as $student) {
                if (count($plans) >= $resumeTarget) break 2;
                if (in_array($student->id, $resumeStudentIds, true)) continue;
                if ($visibility === QuizVisibility::ClassesOnly && ! array_intersect($classIds, $memberships[$student->id] ?? [])) continue;
                if (Attempt::where('quiz_id', $quiz->id)->where('student_id', $student->id)->exists()) continue;
                $startedAt = now()->subMinutes(mt_rand(2, 20));
                if ($quiz->start_date && $startedAt->lt($quiz->start_date)) $startedAt = $quiz->start_date->copy();
                $deadline = $startedAt->copy()->addMinutes($quiz->duration);
                if ($quiz->end_date && $quiz->end_date->lt($deadline)) $deadline = $quiz->end_date->copy();
                if (! $deadline->isFuture()) continue;
                $attempt = $quiz->attempts()->create([
                    'student_id' => $student->id, 'started_at' => $startedAt, 'deadline_at' => $deadline,
                    'status' => AttemptStatus::InProgress, 'score' => null,
                    'created_at' => $startedAt, 'updated_at' => $startedAt,
                ]);
                $plans[] = [$attempt, $student, $questionData];
                $resumeStudentIds[] = $student->id;
            }
        }
        $answers = [];
        foreach ($plans as [$attempt, $student, $data]) {
            foreach ($data['questions']->take(mt_rand(1, max(1, $data['questions']->count()))) as $question) {
                $options = $data['options']->get($question->id, collect());
                $choice = $options->get(mt_rand(0, $options->count() - 1));
                $answers[] = ['attempt_id' => $attempt->id, 'question_id' => $question->id, 'option_id' => $choice->id,
                    'created_at' => $attempt->started_at, 'updated_at' => $attempt->started_at];
            }
        }
        foreach (array_chunk($answers, 500) as $chunk) DB::table('student_answers')->insertOrIgnore($chunk);
    }

    private function printSummary(): void
    {
        $teacherIds = User::where('email', 'like', '%'.self::DOMAIN)->where('role', UserRole::Teacher->value)->pluck('id');
        $studentIds = User::where('email', 'like', '%'.self::DOMAIN)->where('role', UserRole::Student->value)->pluck('id');
        $quizIds = Quiz::whereIn('teacher_id', $teacherIds)->pluck('id');
        $classCount = Schema::hasTable('classrooms') ? Classroom::whereIn('teacher_id', $teacherIds)->count() : 0;
        $attemptStats = DB::table('attempts')->whereIn('quiz_id', $quizIds)->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status');
        $quizStats = Quiz::whereIn('teacher_id', $teacherIds)->select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status');
        $published = Quiz::whereIn('teacher_id', $teacherIds)->where('status', QuizStatus::Published->value);
        $closed = (clone $published)->where('end_date', '<=', now())->count();
        $upcoming = (clone $published)->where('start_date', '>', now())->count();
        $open = max(0, (int) ($quizStats[QuizStatus::Published->value] ?? 0) - $closed - $upcoming);
        $questionCount = Question::whereIn('quiz_id', $quizIds)->count();
        $answerCount = DB::table('student_answers')->join('attempts', 'attempts.id', '=', 'student_answers.attempt_id')->whereIn('attempts.quiz_id', $quizIds)->count();
        $this->table(['Records', 'Count'], [
            ['Teachers', $teacherIds->count()], ['Students', $studentIds->count()], ['Classes', $classCount],
            ['Quizzes open', $open], ['Quizzes upcoming', $upcoming], ['Quizzes closed', $closed],
            ['Quizzes draft', (int) ($quizStats[QuizStatus::Draft->value] ?? 0)],
            ['Questions', $questionCount], ['Attempts submitted', (int) ($attemptStats[AttemptStatus::Submitted->value] ?? 0)],
            ['Attempts expired', (int) ($attemptStats[AttemptStatus::Expired->value] ?? 0)],
            ['Attempts in progress', (int) ($attemptStats[AttemptStatus::InProgress->value] ?? 0)], ['Answers', $answerCount],
        ]);
    }
}
