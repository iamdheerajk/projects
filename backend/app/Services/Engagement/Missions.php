<?php

namespace App\Services\Engagement;

use App\Services\Assessment\AssignmentEvidence;
use App\Services\StudentLearning;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class Missions
{
    public function __construct(private StudentLearning $learning, private AssignmentEvidence $assignments) {}

    public function choices(Collection $enrollments): array
    {
        $choices = [];
        foreach ($enrollments as $enrollment) {
            $lessons = $this->learning->lessons($enrollment->course_id)
                ->leftJoin('video_assets', 'video_assets.id', '=', 'lessons.video_asset_id')
                ->leftJoin('lesson_progress', fn ($join) => $join->on('lesson_progress.lesson_id', '=', 'lessons.id')->where('lesson_progress.enrollment_id', $enrollment->id))
                ->whereNull('lesson_progress.completed_at')
                ->where(fn ($q) => $q->whereNull('lessons.video_asset_id')->orWhere('video_assets.status', 'ready'))
                ->reorder()->orderByRaw('CASE WHEN lesson_progress.updated_at IS NULL THEN 1 ELSE 0 END')
                ->orderByDesc('lesson_progress.updated_at')->orderBy('modules.position')->orderBy('lessons.position')
                ->limit(10)->get(['lessons.id', 'lessons.title', 'video_assets.duration_seconds']);
            $assignments = DB::table('assignments')
                ->leftJoin('submissions', fn ($join) => AssignmentEvidence::latest($join, (string) (int) $enrollment->id))
                ->whereIn('assignments.lesson_id', $lessons->pluck('id'))->orderBy('assignments.id')
                ->get(['assignments.*', 'submissions.status', 'submissions.attempt_number'])->groupBy('lesson_id');
            $quizzes = $this->quizChoices($lessons->pluck('id'), $enrollment->id);
            foreach ($lessons as $lesson) {
                $choices['study'] ??= $lesson;
                if ($lesson->duration_seconds && $lesson->duration_seconds <= 600) {
                    $choices['short'] ??= $lesson;
                }
                $blocked = false;
                foreach ($assignments->get($lesson->id, []) as $assignment) {
                    if ($assignment->status === 'revision_requested') {
                        $choices['revision'] ??= (object) ['id' => $lesson->id, 'assignment_id' => $assignment->id];
                    } elseif ((! $assignment->status || $assignment->status === 'draft') && $this->assignments->mayWork($assignment, $assignment)) {
                        $choices[$assignment->kind === 'practical' ? 'practical' : 'assignment'] ??= $lesson;
                    }
                    $blocked = $blocked || ! $this->assignmentCanBeCompleted($assignment);
                }
                foreach ($quizzes->get($lesson->id, []) as $quiz) {
                    if (! $quiz->passed && $quiz->can_attempt) {
                        $choices['quiz'] ??= $lesson;
                    }
                    $blocked = $blocked || (! $quiz->passed && ! $quiz->can_attempt);
                }
                if (! $blocked) {
                    $choices['lesson'] ??= $lesson;
                }
            }
        }

        return $choices;
    }

    public function today(int $student, Carbon $today, array $choices, Collection $outcomes, int $studySeconds, ?int $dailyGoal): ?array
    {
        $query = DB::table('student_daily_missions')->where('user_id', $student)->where('day', $today->toDateString());
        $row = $query->first();
        if ($row && ! $row->completed_at) {
            $completed = $this->completion($row, $outcomes, $studySeconds);
            if ($completed) {
                $query->update(['completed_at' => $completed, 'updated_at' => now()]);
                $row->completed_at = $completed;
            } elseif (! isset($choices[$row->kind === 'minutes' ? 'study' : $row->kind])) {
                $query->delete();
                $row = null;
            }
        }
        if (! $row && isset($choices['study'])) {
            $eligible = array_intersect_key($choices, array_flip(Outcomes::WEEKLY));
            if ($dailyGoal !== null || $eligible === []) {
                $eligible['minutes'] = $choices['study'];
            }
            $kinds = array_keys($eligible);
            $kind = $kinds[($student + intdiv(Carbon::parse($today->toDateString(), 'UTC')->timestamp, 86400)) % count($kinds)];
            $row = (object) ['kind' => $kind, 'target' => $kind === 'minutes' ? min(20, $dailyGoal ?? 20) : 1,
                'completed_at' => null];
            $row->completed_at = $this->completion($row, $outcomes, $studySeconds);
            DB::table('student_daily_missions')->insert((array) $row + [
                'user_id' => $student, 'day' => $today->toDateString(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        if (! $row) {
            return null;
        }
        $title = match ($row->kind) {
            'lesson' => 'Complete one lesson',
            'quiz' => 'Pass a knowledge check',
            'practical' => 'Submit a practical challenge',
            'assignment' => 'Submit an assignment',
            'minutes' => "Study for {$row->target} minutes",
        };

        return [
            'kind' => $row->kind, 'title' => $title, 'done' => (bool) $row->completed_at,
            'lesson_id' => $row->completed_at ? null : $choices[$row->kind === 'minutes' ? 'study' : $row->kind]->id,
        ];
    }

    public function reconcileRecent(int $student, Carbon $today, Collection $days, array $seconds): void
    {
        DB::table('student_daily_missions')->where('user_id', $student)->whereNull('completed_at')
            ->where('day', '>=', $today->copy()->subDays(30)->toDateString())->where('day', '<', $today->toDateString())
            ->orderBy('id')->each(function (object $row) use ($days, $seconds): void {
                $completed = $this->completion($row, $days->get($row->day, collect()), $seconds[$row->day] ?? 0);
                if ($completed) {
                    DB::table('student_daily_missions')->where('id', $row->id)->update(['completed_at' => $completed, 'updated_at' => now()]);
                }
            });
    }

    private function completion(object $mission, Collection $outcomes, int $studySeconds): mixed
    {
        if ($mission->kind === 'minutes') {
            return $studySeconds >= $mission->target * 60 ? now() : null;
        }

        return $outcomes->firstWhere('kind', $mission->kind)?->occurred_at;
    }

    private function assignmentCanBeCompleted(object $assignment): bool
    {
        if (in_array($assignment->status, ['approved', 'graded'], true)) {
            return true;
        }
        if (in_array($assignment->status, ['submitted', 'pending', 'pending_review', 'under_review', 'reviewed'], true)) {
            return ! $assignment->approval_required;
        }

        return $this->assignments->mayWork($assignment, $assignment);
    }

    private function quizChoices(Collection $lessons, int $enrollment): Collection
    {
        return DB::table('quizzes')->whereIn('lesson_id', $lessons)->select(['quizzes.id', 'lesson_id'])
            ->selectRaw('EXISTS (SELECT 1 FROM quiz_attempts WHERE quiz_attempts.quiz_id = quizzes.id AND quiz_attempts.enrollment_id = ? AND quiz_attempts.score >= quizzes.pass_score) AS passed', [$enrollment])
            ->selectRaw('(EXISTS (SELECT 1 FROM questions WHERE questions.quiz_id = quizzes.id) AND (
                quizzes.attempt_limit IS NULL OR quizzes.attempt_limit > (SELECT COUNT(*) FROM quiz_attempts WHERE quiz_attempts.quiz_id = quizzes.id AND quiz_attempts.enrollment_id = ?)
                OR EXISTS (SELECT 1 FROM quiz_attempts WHERE quiz_attempts.quiz_id = quizzes.id AND quiz_attempts.enrollment_id = ?
                    AND quiz_attempts.submitted_at IS NULL AND (quiz_attempts.expires_at IS NULL OR quiz_attempts.expires_at > ?))
                )) AS can_attempt', [$enrollment, $enrollment, now()])
            ->get()->groupBy('lesson_id');
    }
}
