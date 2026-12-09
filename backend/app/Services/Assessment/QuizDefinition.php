<?php

namespace App\Services\Assessment;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class QuizDefinition
{
    public const KINDS = ['multiple_choice', 'multiple_select', 'true_false', 'fill_blank', 'short_answer'];

    public static function normal(string $answer): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $answer)));
    }

    public function save(Request $request, int $lesson, array $fields): void
    {
        $values = [
            'title' => $fields['title'], 'pass_score' => $fields['pass_score'] ?? 70,
            'time_limit_seconds' => isset($fields['time_minutes']) ? $fields['time_minutes'] * 60 : null,
            'attempt_limit' => $fields['attempt_limit'] ?? null,
            'updated_at' => now(),
        ];
        if ($quiz = $fields['quiz_id'] ?? null) {
            $record = DB::table('quizzes')->where('lesson_id', $lesson)->where('id', $quiz);
            abort_unless($record->lockForUpdate()->first(), 404);
            abort_if(DB::table('quiz_attempts')->where('quiz_id', $quiz)->exists(), 409, 'This quiz has learner attempts.');
            abort_unless($request->boolean('confirm'), 422);
            DB::table('question_options')->whereIn('question_id', DB::table('questions')->where('quiz_id', $quiz)->select('id'))->delete();
            DB::table('questions')->where('quiz_id', $quiz)->delete();
            $record->update($values);
        } else {
            $quiz = DB::table('quizzes')->insertGetId($values + ['lesson_id' => $lesson, 'created_at' => now()]);
        }

        foreach ($fields['questions'] as $index => $question) {
            $kind = $question['kind'] ?? 'multiple_choice';
            $options = $kind === 'true_false' ? ['True', 'False'] : ($question['options'] ?? []);
            $correct = isset($question['correct']) ? (array) $question['correct'] : [];
            $correct = array_map('intval', $correct);
            $accepted = $question['accepted_answers'] ?? [];

            $valid = match ($kind) {
                'fill_blank' => $accepted !== [] && ! in_array('', array_map(self::normal(...), $accepted), true),
                'short_answer' => true,
                'multiple_select' => count($options) >= 3 && count($correct) >= 2 && count($correct) < count($options),
                default => count($options) >= 2 && count($correct) === 1,
            };
            $choice = in_array($kind, ['multiple_choice', 'multiple_select', 'true_false'], true);
            if (! $valid || ($choice && (array_diff($correct, array_keys($options)) || count(array_unique($correct)) !== count($correct)))) {
                throw ValidationException::withMessages(["questions.$index" => 'Provide the options and correct answers required by this question type.']);
            }
            $id = DB::table('questions')->insertGetId([
                'quiz_id' => $quiz, 'position' => $index + 1, 'prompt' => $question['prompt'], 'kind' => $kind,
                'accepted_answers' => $kind === 'fill_blank' ? json_encode($accepted, JSON_THROW_ON_ERROR) : null,
                'explanation' => $question['explanation'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($choice) {
                foreach ($options as $position => $option) {
                    DB::table('question_options')->insert([
                        'question_id' => $id, 'position' => $position + 1, 'body' => $option,
                        'is_correct' => in_array($position, $correct, true), 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }
}
