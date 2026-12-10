<?php

namespace App\Services\Assessment;

use App\Events\AutomationOccurred;
use App\Services\LessonCompletion;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class QuizAttempts
{
    public function __construct(private LessonCompletion $completion) {}

    public function query(int $quiz, int $enrollment): Builder
    {
        return DB::table('quiz_attempts')->where('quiz_id', $quiz)->where('enrollment_id', $enrollment);
    }

    public function questions(int $quiz)
    {
        $questions = DB::table('questions')->where('quiz_id', $quiz)->orderBy('position')->get(['id', 'prompt', 'kind']);
        $options = DB::table('question_options')->whereIn('question_id', $questions->pluck('id'))->orderBy('position')
            ->get(['id', 'question_id', 'body'])->groupBy('question_id');

        return $questions->map(fn ($question) => (array) $question + ['options' => $options->get($question->id, collect())->values()]);
    }

    public function create(object $quiz, object $enrollment, string $key): object
    {
        $query = $this->query($quiz->id, $enrollment->id);
        $number = (int) (clone $query)->max('attempt_number');
        abort_if($quiz->attempt_limit && $number >= $quiz->attempt_limit, 409, 'The attempt limit has been reached.');
        $id = DB::table('quiz_attempts')->insertGetId([
            'quiz_id' => $quiz->id, 'enrollment_id' => $enrollment->id, 'attempt_number' => $number + 1,
            'operation_key' => $key, 'started_at' => now(), 'expires_at' => $quiz->time_limit_seconds ? now()->addSeconds($quiz->time_limit_seconds) : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $query->find($id);
    }

    public function expire(object $attempt, object $lesson, object $enrollment): object
    {
        if (! $attempt->submitted_at && $attempt->expires_at && Carbon::parse($attempt->expires_at)->lte(now())) {
            $this->finalize($attempt, $lesson, $enrollment, json_decode($attempt->draft_answers ?? '[]', true), true);

            return DB::table('quiz_attempts')->find($attempt->id);
        }

        return $attempt;
    }

    public function validateAnswers(int $quiz, array $input, bool $complete = false): array
    {
        $questions = DB::table('questions')->where('quiz_id', $quiz)->lockForUpdate()->get()->keyBy('id');
        $optionIds = DB::table('question_options')->whereIn('question_id', $questions->keys())->lockForUpdate()->get()
            ->groupBy('question_id')->map(fn ($group) => $group->pluck('id')->map(fn ($id) => (int) $id)->all());
        $answers = [];
        foreach ($input as $answer) {
            $id = (int) $answer['question_id'];
            $kind = $questions->get($id)?->kind;
            $options = array_map('intval', $answer['options'] ?? []);
            $text = trim($answer['text'] ?? '');
            $valid = match ($kind) {
                'multiple_choice', 'true_false' => count($options) === 1 && $text === '',
                'multiple_select' => count($options) >= 1 && $text === '',
                'fill_blank', 'short_answer' => $options === [] && $text !== '',
                default => false,
            };
            if (! $valid || count(array_unique($options)) !== count($options) || isset($answers[$id]) || array_diff($options, $optionIds->get($id, []))) {
                throw ValidationException::withMessages(['answers' => 'Use valid answers for each question in this quiz.']);
            }
            sort($options);
            $answers[$id] = ['question_id' => $id, 'options' => $options, 'text' => $text];
        }
        if ($questions->isEmpty() || ($complete && count($answers) !== $questions->count())) {
            throw ValidationException::withMessages(['answers' => 'Answer every question before submitting.']);
        }

        return array_values($answers);
    }

    public function finalize(object $attempt, object $lesson, object $enrollment, array $answers, bool $expired = false): void
    {
        $questions = DB::table('questions')->where('quiz_id', $attempt->quiz_id)->get();
        $correctOptions = DB::table('question_options')->whereIn('question_id', $questions->pluck('id'))
            ->where('is_correct', true)->get()->groupBy('question_id');
        $byQuestion = collect($answers)->keyBy('question_id');
        $rows = [];
        foreach ($questions as $question) {
            $answer = $byQuestion->get($question->id);
            $expected = $correctOptions->get($question->id, collect())->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $correct = match (true) {
                ! $answer => false,
                $question->kind === 'short_answer' => null,
                $question->kind === 'fill_blank' => in_array(QuizDefinition::normal($answer['text']), array_map(QuizDefinition::normal(...), json_decode($question->accepted_answers ?? '[]', true)), true),
                default => $answer['options'] === $expected,
            };
            $rows[] = [
                'quiz_attempt_id' => $attempt->id, 'question_id' => $question->id, 'is_correct' => $correct,
                'selected_options' => json_encode($answer['options'] ?? [], JSON_THROW_ON_ERROR), 'response' => $answer['text'] ?? null,
                'question_option_id' => count($answer['options'] ?? []) === 1 ? $answer['options'][0] : null,
                'created_at' => now(), 'updated_at' => now(),
            ];
        }
        DB::table('quiz_answers')->insert($rows);
        DB::table('quiz_attempts')->where('id', $attempt->id)->update([
            'submitted_at' => $expired ? $attempt->expires_at : now(), 'draft_answers' => null, 'revision' => $attempt->revision + 1, 'updated_at' => now(),
        ]);
        $this->score($attempt->id, $lesson, $enrollment);
    }

    public function score(int $attempt, object $lesson, object $enrollment): void
    {
        $answers = DB::table('quiz_answers')->where('quiz_attempt_id', $attempt)->get(['is_correct']);
        if ($answers->isEmpty() || $answers->contains(fn ($answer) => $answer->is_correct === null)) {
            return;
        }
        $score = intdiv($answers->where('is_correct', true)->count() * 100, $answers->count());
        DB::table('quiz_attempts')->where('id', $attempt)->update(['score' => $score, 'updated_at' => now()]);
        $quiz = DB::table('quiz_attempts')->where('id', $attempt)->value('quiz_id');
        event(new AutomationOccurred('quiz.completed', (string) $attempt, $enrollment->user_id, ['quiz_id' => $quiz, 'attempt_id' => $attempt]));
        $this->completion->reconcile($lesson, $enrollment);
    }

    public function result(object $quiz, object $attempt): array
    {
        $submitted = (bool) $attempt->submitted_at;
        $status = ! $submitted ? 'in_progress' : ($attempt->score === null ? 'under_review' : 'graded');

        return [
            'id' => $attempt->id, 'attempt_number' => $attempt->attempt_number, 'status' => $status, 'revision' => $attempt->revision,
            'expires_at' => $attempt->expires_at ? Carbon::parse($attempt->expires_at)->toISOString() : null,
            'score' => $attempt->score, 'passed' => $attempt->score === null ? null : $attempt->score >= $quiz->pass_score,
            'draft' => ! $submitted ? json_decode($attempt->draft_answers ?? '[]', true) : [],
            'feedback' => ! $submitted ? [] : DB::table('quiz_answers')->join('questions', 'questions.id', '=', 'quiz_answers.question_id')
                ->where('quiz_attempt_id', $attempt->id)->orderBy('questions.position')
                ->get(['question_id', 'questions.prompt', 'questions.explanation', 'quiz_answers.feedback', 'quiz_answers.is_correct']),
        ];
    }
}
