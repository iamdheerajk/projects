<?php

namespace App\Http\Controllers\Api\V1\Assessment;

use App\Events\AutomationOccurred;
use App\Models\Course;
use App\Services\AdminAudit;
use App\Services\Assessment\AssignmentEvidence;
use App\Services\Assessment\QuizAttempts;
use App\Services\LessonCompletion;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReviewController
{
    public function __construct(private AssignmentEvidence $evidence, private LessonCompletion $completion, private AdminAudit $audit) {}

    public function queue(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Course::class);
        $mode = $request->validate([
            'kind' => ['nullable', 'in:assignments,quizzes'], 'state' => ['nullable', 'in:pending,all'],
            'page' => ['nullable', 'integer', 'between:1,10000'],
        ]);
        $pending = ($mode['state'] ?? 'pending') === 'pending';
        if (($mode['kind'] ?? 'assignments') === 'quizzes') {
            $query = DB::table('quiz_attempts')->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
                ->join('lessons', 'lessons.id', '=', 'quizzes.lesson_id')->whereNotNull('quiz_attempts.submitted_at')
                ->whereExists(fn ($q) => $q->from('quiz_answers')->join('questions', 'questions.id', '=', 'quiz_answers.question_id')
                    ->whereColumn('quiz_answers.quiz_attempt_id', 'quiz_attempts.id')->where('questions.kind', 'short_answer'))
                ->when($pending, fn ($q) => $q->whereNull('quiz_attempts.score'))
                ->join('enrollments', 'enrollments.id', '=', 'quiz_attempts.enrollment_id')
                ->select(['quiz_attempts.id', 'quizzes.title', 'quiz_attempts.attempt_number', 'quiz_attempts.submitted_at', 'quiz_attempts.score'])
                ->selectRaw("CASE WHEN quiz_attempts.score IS NULL THEN 'under_review' ELSE 'graded' END AS status")
                ->latest('quiz_attempts.submitted_at')->latest('quiz_attempts.id');
        } else {
            $query = DB::table('submissions')->join('assignments', 'assignments.id', '=', 'submissions.assignment_id')
                ->join('lessons', 'lessons.id', '=', 'assignments.lesson_id')->whereNotNull('submissions.submitted_at')
                ->when($pending, fn ($q) => $q->whereIn('submissions.status', ['submitted', 'under_review', 'pending', 'pending_review']))
                ->join('enrollments', 'enrollments.id', '=', 'submissions.enrollment_id')
                ->select(['submissions.id', 'assignments.title', 'submissions.status', 'submissions.attempt_number', 'submissions.submitted_at'])
                ->latest('submissions.submitted_at')->latest('submissions.id');
        }
        $query->join('modules', 'modules.id', '=', 'lessons.module_id')
            ->join('courses', 'courses.id', '=', 'modules.course_id')->join('users', 'users.id', '=', 'enrollments.user_id')
            ->addSelect(['courses.title as course_title', 'users.name as student_name']);
        $this->scope($request, $query);

        return $this->result($query->paginate(15));
    }

    public function assignment(int $submission): JsonResponse
    {
        [$entry, $item, $lesson, $enrollment] = $this->assignmentContext($submission);

        return $this->result([
            'submission' => $this->evidence->submission($entry), 'instructions' => $item->instructions,
            'title' => $item->title, 'lesson_title' => $lesson->title, 'student_name' => DB::table('users')->where('id', $enrollment->user_id)->value('name'),
            'rubric' => $this->evidence->criteria($item->rubric_id), 'skills' => $this->evidence->skills($item),
            'code_language' => $item->code_language,
        ]);
    }

    public function reviewAssignment(Request $request, int $submission): JsonResponse
    {
        $fields = $request->validate([
            'action' => ['required', 'in:review,revise,approve,grade'], 'revision' => ['required', 'integer', 'min:0'],
            'feedback' => ['required_unless:action,review', 'nullable', 'string', 'max:12000'],
            'score' => ['nullable', 'numeric', 'between:0,100', 'decimal:0,2'],
            'scores' => ['sometimes', 'array', 'list', 'max:12'],
            'scores.*' => ['array:criterion_id,points,comment'],
            'scores.*.criterion_id' => ['required', 'integer', 'distinct'],
            'scores.*.points' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'scores.*.comment' => ['nullable', 'string', 'max:1500'],
            'verify_skills' => ['sometimes', 'array', 'list', 'max:50'],
            'verify_skills.*' => ['required', 'integer', 'distinct'],
        ]);
        [, , , $owner] = $this->assignmentContext($submission);

        return DB::transaction(function () use ($request, $submission, $owner, $fields): JsonResponse {
            DB::table('users')->where('id', $owner->user_id)->lockForUpdate()->first();
            [$entry, $item, $lesson, $enrollment] = $this->assignmentContext($submission, true);
            abort_unless((int) $entry->revision === (int) $fields['revision'], 409);
            abort_unless(in_array($entry->status, ['submitted', 'pending', 'pending_review', 'under_review'], true), 409);
            $action = $fields['action'];
            $next = match ($action) {
                'review' => 'under_review', 'revise' => 'revision_requested', 'approve' => 'approved', 'grade' => 'graded',
            };
            if ($action !== 'review') {
                $this->recordReview($entry, $item, $enrollment, $request->user()->id, $fields);
            }

            DB::table('submissions')->where('id', $entry->id)->update([
                'status' => $next, 'revision' => $entry->revision + 1, 'updated_at' => now(),
            ]);
            $this->audit->record($request->user(), 'assessment.assignment.'.$action, 'submission', $entry->id);
            if ($action !== 'review') {
                event(new AutomationOccurred('assignment.reviewed', "{$entry->id}:{$entry->revision}", $enrollment->user_id,
                    ['assignment_id' => $item->id, 'submission_id' => $entry->id]));
            }
            if (in_array($next, ['approved', 'graded'], true)) {
                $this->completion->reconcile($lesson, $enrollment);
            }

            return $this->result($this->evidence->submission(DB::table('submissions')->find($entry->id)));
        }, attempts: 3);
    }

    public function file(int $submission, int $file): StreamedResponse
    {
        $this->assignmentContext($submission);

        return $this->evidence->download($submission, $file);
    }

    public function quiz(int $attempt): JsonResponse
    {
        [$entry, $quiz] = $this->quizContext($attempt);
        $answers = $this->shortAnswers($attempt)->orderBy('questions.position')
            ->get(['quiz_answers.id', 'questions.prompt', 'questions.explanation', 'quiz_answers.response', 'quiz_answers.is_correct', 'quiz_answers.feedback']);

        return $this->result(['id' => $entry->id, 'title' => $quiz->title, 'score' => $entry->score, 'revision' => $entry->revision, 'answers' => $answers]);
    }

    public function reviewQuiz(Request $request, int $attempt, QuizAttempts $grading): JsonResponse
    {
        $fields = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'answers' => ['required', 'array', 'list', 'max:30'],
            'answers.*' => ['array:id,correct,feedback'], 'answers.*.id' => ['required', 'integer', 'distinct'],
            'answers.*.correct' => ['required', 'boolean'],
            'answers.*.feedback' => ['required', 'string', 'max:2000'],
        ]);
        [, , , $owner] = $this->quizContext($attempt);

        return DB::transaction(function () use ($request, $attempt, $grading, $fields, $owner): JsonResponse {
            DB::table('users')->where('id', $owner->user_id)->lockForUpdate()->first();
            [$entry, , $lesson, $enrollment] = $this->quizContext($attempt, true);
            abort_unless($entry->score === null && (int) $entry->revision === (int) $fields['revision'], 409);
            $ids = $this->shortAnswers($attempt)->whereNull('quiz_answers.is_correct')->pluck('quiz_answers.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $received = collect($fields['answers'])->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            if ($ids !== $received) {
                throw ValidationException::withMessages(['answers' => 'Review each unanswered grading decision for this attempt.']);
            }
            foreach ($fields['answers'] as $answer) {
                DB::table('quiz_answers')->where('id', $answer['id'])->update([
                    'is_correct' => $answer['correct'], 'feedback' => $answer['feedback'], 'updated_at' => now(),
                ]);
            }
            DB::table('quiz_attempts')->where('id', $attempt)->increment('revision');
            $grading->score($attempt, $lesson, $enrollment);
            $this->audit->record($request->user(), 'assessment.quiz.graded', 'quiz_attempt', $attempt);

            return $this->quiz($attempt);
        }, attempts: 3);
    }

    private function recordReview(object $entry, object $item, object $enrollment, int $actor, array $fields): void
    {
        $accept = in_array($fields['action'], ['approve', 'grade'], true);
        $criteria = $this->evidence->criteria($item->rubric_id)->keyBy('id');
        $scores = collect($fields['scores'] ?? [])->keyBy('criterion_id');
        $verification = array_map('intval', $fields['verify_skills'] ?? []);
        $skills = $this->evidence->skills($item)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($scores->keys()->diff($criteria->keys())->isNotEmpty() || ($accept && $criteria->count() !== $scores->count())) {
            throw ValidationException::withMessages(['scores' => 'Score every criterion in this assignment rubric.']);
        }
        if ((! $accept && $verification) || array_diff($verification, $skills)) {
            throw ValidationException::withMessages(['verify_skills' => 'Only linked skills may be verified on an accepted submission.']);
        }
        foreach ($scores as $id => $score) {
            if ($score['points'] > $criteria[$id]->max_score) {
                throw ValidationException::withMessages(['scores' => 'Rubric points cannot exceed the criterion maximum.']);
            }
        }
        $score = $scores->isNotEmpty() ? round(100 * $scores->sum('points') / $criteria->sum('max_score'), 2) : ($fields['score'] ?? null);
        if ($fields['action'] === 'grade' && $score === null) {
            throw ValidationException::withMessages(['score' => 'Give the submission a score before grading it.']);
        }
        DB::table('submission_reviews')->upsert([
            'submission_id' => $entry->id, 'reviewer_id' => $actor, 'feedback' => $fields['feedback'], 'score' => $score,
            'created_at' => now(), 'updated_at' => now(),
        ], ['submission_id', 'reviewer_id'], ['feedback', 'score', 'updated_at']);
        $review = DB::table('submission_reviews')->where('submission_id', $entry->id)->where('reviewer_id', $actor)->value('id');
        DB::table('review_scores')->where('submission_review_id', $review)->delete();
        foreach ($scores as $id => $value) {
            DB::table('review_scores')->insert([
                'submission_review_id' => $review, 'rubric_criterion_id' => $id, 'score' => $value['points'],
                'comment' => $value['comment'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        if ($accept) {
            foreach ($skills as $skill) {
                $verified = in_array($skill, $verification, true);
                DB::table('skill_evidence')->insert([
                    'submission_id' => $entry->id, 'skill_id' => $skill, 'user_id' => $enrollment->user_id,
                    'title' => $item->title, 'level' => $verified ? 'verified' : 'assessed',
                    'verified_by' => $verified ? $actor : null, 'verified_at' => $verified ? now() : null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    private function shortAnswers(int $attempt): Builder
    {
        return DB::table('quiz_answers')->join('questions', 'questions.id', '=', 'quiz_answers.question_id')
            ->where('quiz_answers.quiz_attempt_id', $attempt)->where('questions.kind', 'short_answer')->whereNotNull('quiz_answers.response');
    }

    private function assignmentContext(int $id, bool $lock = false): array
    {
        $query = DB::table('submissions')->whereNotNull('submitted_at');
        $entry = ($lock ? $query->lockForUpdate() : $query)->find($id);
        abort_unless($entry, 404);
        $item = DB::table('assignments')->find($entry->assignment_id);

        return [$entry, $item, ...$this->context($item->lesson_id, $entry->enrollment_id)];
    }

    private function quizContext(int $id, bool $lock = false): array
    {
        $query = DB::table('quiz_attempts')->whereNotNull('submitted_at');
        $entry = ($lock ? $query->lockForUpdate() : $query)->find($id);
        abort_unless($entry, 404);
        $quiz = DB::table('quizzes')->find($entry->quiz_id);

        return [$entry, $quiz, ...$this->context($quiz->lesson_id, $entry->enrollment_id)];
    }

    private function context(int $id, int $enrollment): array
    {
        $lesson = DB::table('lessons')->join('modules', 'modules.id', '=', 'lessons.module_id')
            ->where('lessons.id', $id)->first(['lessons.*', 'modules.course_id']);
        Gate::authorize('update', Course::query()->findOrFail($lesson->course_id));

        return [$lesson, DB::table('enrollments')->find($enrollment)];
    }

    private function scope(Request $request, Builder $query): void
    {
        if (! $request->user()->can('portal.admin')) {
            $query->whereExists(fn ($q) => $q->from('course_instructors')
                ->whereColumn('course_instructors.course_id', 'courses.id')->where('instructor_id', $request->user()->id));
        }
    }

    private function result(mixed $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
