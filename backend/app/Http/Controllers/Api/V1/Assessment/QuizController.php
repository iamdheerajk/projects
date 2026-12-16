<?php

namespace App\Http\Controllers\Api\V1\Assessment;

use App\Services\Assessment\QuizAttempts;
use App\Services\LessonCompletion;
use App\Services\StudentLearning;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuizController
{
    public function __construct(private StudentLearning $learning, private QuizAttempts $attempts) {}

    public function show(Request $request, int $lesson, int $quiz): JsonResponse
    {
        return $this->locked($request, $lesson, $quiz, function ($definition, $row, $enrollment) use ($request): array {
            $scope = $this->attempts->query($definition->id, $enrollment->id);
            $active = (clone $scope)->whereNull('submitted_at')->latest('id')->first();
            if ($active) {
                $active = $this->attempts->expire($active, $row, $enrollment);
            }

            return [
                'title' => $definition->title, 'questions' => $this->attempts->questions($definition->id), 'pass_score' => $definition->pass_score,
                'time_limit_seconds' => $definition->time_limit_seconds, 'attempt_limit' => $definition->attempt_limit,
                'attempts_used' => $scope->count(), 'server_time' => now()->toISOString(), 'csrf_token' => $request->hasSession() ? $request->session()->token() : null,
                'attempt' => $active && ! $active->submitted_at ? $this->attempts->result($definition, $active) : null,
                'history' => $scope->whereNotNull('submitted_at')->latest('id')->limit(20)->get(['id', 'attempt_number', 'score', 'submitted_at']),
            ];
        });
    }

    public function start(Request $request, int $lesson, int $quiz): JsonResponse
    {
        $key = $request->validate(['operation_key' => ['required', 'uuid']])['operation_key'];

        return $this->locked($request, $lesson, $quiz, function ($definition, $row, $enrollment) use ($key): array {
            $scope = $this->attempts->query($definition->id, $enrollment->id);
            $attempt = (clone $scope)->where('operation_key', $key)->first();
            if ($attempt) {
                $attempt = $this->attempts->expire($attempt, $row, $enrollment);
            } else {
                $active = $scope->whereNull('submitted_at')->latest('id')->first();
                $active = $active ? $this->attempts->expire($active, $row, $enrollment) : null;
                $limitReached = $definition->attempt_limit && (int) ($active?->attempt_number ?? 0) >= $definition->attempt_limit;
                $attempt = $active && (! $active->submitted_at || $limitReached) ? $active : $this->attempts->create($definition, $enrollment, $key);
            }

            return $this->attempts->result($definition, $attempt) + ['server_time' => now()->toISOString()];
        });
    }

    public function result(Request $request, int $lesson, int $quiz, int $attempt): JsonResponse
    {
        return $this->locked($request, $lesson, $quiz, function ($definition, $row, $enrollment) use ($attempt): array {
            $entry = $this->attempts->query($definition->id, $enrollment->id)->find($attempt);
            abort_unless($entry, 404);

            return $this->attempts->result($definition, $this->attempts->expire($entry, $row, $enrollment));
        });
    }

    public function update(Request $request, int $lesson, int $quiz, int $attempt): JsonResponse
    {
        $fields = $request->validate([
            'action' => ['required', 'in:save,submit'], 'revision' => ['required', 'integer', 'min:0'],
            'answers' => ['present', 'array', 'list', 'max:30'], 'answers.*' => ['array:question_id,options,text'],
            'answers.*.question_id' => ['required', 'integer', 'distinct', 'min:1'],
            'answers.*.options' => ['sometimes', 'array', 'list', 'max:6'],
            'answers.*.options.*' => ['required', 'integer', 'min:1'],
            'answers.*.text' => ['nullable', 'string', 'max:3000'],
        ]);

        return $this->locked($request, $lesson, $quiz, function ($definition, $row, $enrollment) use ($fields, $attempt): array {
            $entry = $this->attempts->query($definition->id, $enrollment->id)->find($attempt);
            abort_unless($entry, 404);
            $entry = $this->attempts->expire($entry, $row, $enrollment);
            if (! $entry->submitted_at) {
                abort_unless((int) $entry->revision === (int) $fields['revision'], 409, 'This attempt changed. Reload the saved answers.');
                $submit = $fields['action'] === 'submit';
                $answers = $this->attempts->validateAnswers($definition->id, $fields['answers'], $submit);
                if ($submit) {
                    $this->attempts->finalize($entry, $row, $enrollment, $answers);
                } else {
                    DB::table('quiz_attempts')->where('id', $entry->id)->update([
                        'draft_answers' => json_encode($answers, JSON_THROW_ON_ERROR), 'revision' => $entry->revision + 1, 'updated_at' => now(),
                    ]);
                }
                $entry = DB::table('quiz_attempts')->find($entry->id);
            }

            return $this->attempts->result($definition, $entry);
        });
    }

    public function legacyGrade(Request $request, int $lesson, int $quiz, LessonCompletion $completion): JsonResponse
    {
        $input = $request->validate([
            'operation_key' => ['required', 'uuid'], 'answers' => ['required', 'array', 'list', 'min:1', 'max:30'],
            'answers.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);

        return $this->locked($request, $lesson, $quiz, function ($definition, $row, $enrollment) use ($input, $completion): array {
            abort_if($definition->time_limit_seconds || $definition->attempt_limit ||
                DB::table('questions')->where('quiz_id', $definition->id)->where('kind', '!=', 'multiple_choice')->exists(),
                409, 'Start an attempt before submitting this quiz.');
            $scope = $this->attempts->query($definition->id, $enrollment->id);
            $replay = (clone $scope)->where('operation_key', $input['operation_key'])->whereNotNull('submitted_at')->first();
            if ($replay) {
                return ['score' => (int) $replay->score, 'passed' => $replay->score >= $definition->pass_score];
            }
            abort_if($scope->whereNull('submitted_at')->exists(), 409, 'Submit your active attempt.');
            $options = DB::table('question_options')->whereIn('id', $input['answers'])->get();
            if ($options->count() !== count($input['answers'])) {
                throw ValidationException::withMessages(['answers' => 'Select an existing option for each question.']);
            }
            $answers = $this->attempts->validateAnswers($definition->id, $options->map(fn ($option) => [
                'question_id' => $option->question_id, 'options' => [$option->id],
            ])->all(), true);
            $attempt = $this->attempts->create($definition, $enrollment, $input['operation_key']);
            $this->attempts->finalize($attempt, $row, $enrollment, $answers);
            $score = (int) DB::table('quiz_attempts')->where('id', $attempt->id)->value('score');

            return ['score' => $score, 'passed' => $score >= $definition->pass_score] + $completion->reconcile($row, $enrollment);
        });
    }

    private function locked(Request $request, int $lesson, int $quiz, Closure $callback): JsonResponse
    {
        return DB::transaction(function () use ($request, $lesson, $quiz, $callback): JsonResponse {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            [$row, $enrollment] = $this->learning->requireLesson($request->user(), $lesson);
            $definition = DB::table('quizzes')->where('lesson_id', $lesson)->where('id', $quiz)->lockForUpdate()->first();
            abort_unless($definition, 404);

            return response()->json(['data' => $callback($definition, $row, $enrollment)])->header('Cache-Control', 'no-store');
        }, attempts: 3);
    }
}
