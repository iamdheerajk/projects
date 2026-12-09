<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Services\LessonCompletion;
use App\Services\StudentLearning;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LessonWorkController
{
    public function __construct(private StudentLearning $learning) {}

    public function notes(Request $request, int $lesson): JsonResponse
    {
        [, $enrollment] = $this->learning->requireLesson($request->user(), $lesson);
        $note = $this->noteQuery($enrollment->id, $lesson)->first();

        return $this->result(['body' => $note?->body ?? '', 'revision' => (int) ($note?->revision ?? 0)]);
    }

    public function saveNotes(Request $request, int $lesson): JsonResponse
    {
        $fields = $request->validate(['body' => ['present', 'nullable', 'string', 'max:12000'], 'revision' => ['required', 'integer', 'min:0']]);
        $body = $fields['body'] ?? '';

        return DB::transaction(function () use ($request, $lesson, $fields, $body): JsonResponse {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            [, $enrollment] = $this->learning->requireLesson($request->user(), $lesson);
            $query = $this->noteQuery($enrollment->id, $lesson);
            $existing = $query->first();
            if ($existing && $existing->body === $body) {
                return $this->result(['body' => $body, 'revision' => (int) $existing->revision]);
            }
            abort_unless((int) ($existing?->revision ?? 0) === (int) $fields['revision'], 409);
            $revision = (int) $fields['revision'] + 1;
            $query->updateOrInsert(['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson], [
                'body' => $body, 'revision' => $revision, 'created_at' => $existing?->created_at ?? now(), 'updated_at' => now(),
            ]);

            return $this->result(['body' => $body, 'revision' => $revision]);
        }, attempts: 3);
    }

    public function quiz(Request $request, int $lesson, int $quiz): JsonResponse
    {
        $this->learning->requireLesson($request->user(), $lesson);
        $item = DB::table('quizzes')->where('lesson_id', $lesson)->find($quiz);
        abort_unless($item, 404);
        $questions = DB::table('questions')->where('quiz_id', $quiz)->orderBy('position')->get(['id', 'prompt']);
        $options = DB::table('question_options')->whereIn('question_id', $questions->pluck('id'))->orderBy('position')
            ->get(['id', 'question_id', 'body'])->groupBy('question_id');

        return $this->result(['title' => $item->title, 'questions' => $questions->map(fn ($question) => (array) $question + [
            'options' => $options->get($question->id, collect())->values(),
        ]), 'pass_score' => LessonCompletion::PASS_SCORE]);
    }

    public function grade(Request $request, int $lesson, int $quiz, LessonCompletion $completion): JsonResponse
    {
        $fields = $request->validate([
            'operation_key' => ['required', 'uuid'],
            'answers' => ['required', 'array', 'list', 'min:1', 'max:30'], 'answers.*' => ['required', 'integer', 'distinct', 'min:1'],
        ]);

        return DB::transaction(function () use ($request, $lesson, $quiz, $completion, $fields): JsonResponse {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            [$row, $enrollment] = $this->learning->requireLesson($request->user(), $lesson);
            abort_unless(DB::table('quizzes')->where('lesson_id', $lesson)->where('id', $quiz)->lockForUpdate()->first(), 404);
            $attempts = DB::table('quiz_attempts')->where('quiz_id', $quiz)->where('enrollment_id', $enrollment->id);
            $replay = (clone $attempts)->where('operation_key', $fields['operation_key'])->first();
            if ($replay) {
                return $this->result(['score' => (int) $replay->score, 'passed' => $replay->score >= LessonCompletion::PASS_SCORE]);
            }

            $questions = DB::table('questions')->where('quiz_id', $quiz)->lockForUpdate()->pluck('id');
            $options = DB::table('question_options')->whereIn('id', $fields['answers'])->whereIn('question_id', $questions)->lockForUpdate()->get();
            if ($questions->isEmpty() || $options->count() !== $questions->count() || $options->count() !== count($fields['answers']) || $options->pluck('question_id')->unique()->count() !== $questions->count()) {
                throw ValidationException::withMessages(['answers' => 'Choose one answer for every question in this knowledge check.']);
            }
            $score = intdiv(100 * $options->where('is_correct', true)->count(), $questions->count());
            $attempt = DB::table('quiz_attempts')->insertGetId([
                'quiz_id' => $quiz, 'enrollment_id' => $enrollment->id, 'attempt_number' => ((int) $attempts->max('attempt_number')) + 1,
                'operation_key' => $fields['operation_key'], 'score' => $score,
                'started_at' => now(), 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('quiz_answers')->insert($options->map(fn ($option) => [
                'quiz_attempt_id' => $attempt, 'question_id' => $option->question_id, 'question_option_id' => $option->id,
                'created_at' => now(), 'updated_at' => now(),
            ])->all());

            return $this->result(['score' => $score, 'passed' => $score >= LessonCompletion::PASS_SCORE] + $completion->reconcile($row, $enrollment));
        }, attempts: 3);
    }

    private function noteQuery(int $enrollment, int $lesson)
    {
        return DB::table('lesson_notes')->where('enrollment_id', $enrollment)->where('lesson_id', $lesson);
    }

    private function result(array $payload): JsonResponse
    {
        return response()->json(['data' => $payload])->header('Cache-Control', 'no-store');
    }
}
