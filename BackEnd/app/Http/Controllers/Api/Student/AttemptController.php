<?php

namespace App\Http\Controllers\Api\Student;

use App\Enums\AttemptStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveAnswerRequest;
use App\Http\Requests\SubmitAttemptRequest;
use App\Http\Resources\StudentAnswerResource;
use App\Http\Resources\StudentAttemptHistoryResource;
use App\Http\Resources\StudentAttemptResource;
use App\Http\Resources\StudentAttemptResultResource;
use App\Models\Attempt;
use App\Models\Quiz;
use App\Services\AttemptFinalizer;
use App\Services\SaveAttemptAnswer;
use App\Services\StartAttempt;
use App\Services\SubmitAttempt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AttemptController extends Controller
{
    public function start(Quiz $quiz, StartAttempt $starter): JsonResponse
    {
        $this->authorize('create', Attempt::class);
        $result = $starter->start(request()->user(), $quiz);
        $resource = (new StudentAttemptResource($result['attempt']))->response();

        return $resource->setStatusCode($result['resumed'] ? 200 : 201);
    }

    public function index(AttemptFinalizer $finalizer): AnonymousResourceCollection
    {
        $studentId = request()->user()->id;
        $this->authorize('viewAny', Attempt::class);
        $finalizer->expirePastDeadlines($studentId);

        return StudentAttemptHistoryResource::collection(
            Attempt::query()->where('student_id', $studentId)->with('quiz')->latest()->paginate(15)
        );
    }

    public function show(Attempt $attempt, AttemptFinalizer $finalizer): StudentAttemptResource
    {
        $this->authorize('view', $attempt);
        $attempt = $finalizer->expireIfPast($attempt);

        return new StudentAttemptResource($attempt->refresh()->load('quiz.questions.options', 'studentAnswers'));
    }

    public function saveAnswer(
        SaveAnswerRequest $request,
        Attempt $attempt,
        SaveAttemptAnswer $saver,
    ): JsonResponse|StudentAnswerResource {
        $result = $saver->save($attempt, $request->validated());
        if (! $result['saved']) {
            return response()->json([
                'message' => $result['attempt']->status === AttemptStatus::InProgress
                    ? 'The attempt deadline has passed.'
                    : 'This attempt is already finalized.',
            ], 409);
        }

        $answer = $result['attempt']->studentAnswers()
            ->where('question_id', $request->validated('question_id'))
            ->firstOrFail();

        return new StudentAnswerResource($answer);
    }

    public function submit(
        SubmitAttemptRequest $request,
        Attempt $attempt,
        SubmitAttempt $submitter,
    ): StudentAttemptResultResource {
        $attempt = $submitter->submit($attempt, $request->validated('answers', []));

        return new StudentAttemptResultResource($this->loadResultRelations($attempt));
    }

    public function result(Attempt $attempt, AttemptFinalizer $finalizer): JsonResponse|StudentAttemptResultResource
    {
        $this->authorize('result', $attempt);
        $attempt = $finalizer->expireIfPast($attempt);
        $attempt->refresh()->load('quiz');

        if ($attempt->status === AttemptStatus::InProgress) {
            return response()->json(['message' => 'The result is not available until the attempt is finalized.'], 409);
        }

        return new StudentAttemptResultResource($this->loadResultRelations($attempt));
    }

    private function loadResultRelations(Attempt $attempt): Attempt
    {
        $attempt->loadMissing('quiz.questions.options', 'studentAnswers.option');

        return $attempt;
    }
}
