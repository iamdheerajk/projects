<?php

namespace App\Services;

use App\Events\AutomationOccurred;
use App\Services\Assessment\AssignmentEvidence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class LessonCompletion
{
    public const VIDEO_PERCENT = 90;

    public const PASS_SCORE = 70;

    public function __construct(private StudentLearning $learning) {}

    public function evidence(object $lesson, object $enrollment, ?object $progress): array
    {
        $asset = $lesson->video_asset_id ? DB::table('video_assets')->find($lesson->video_asset_id) : null;
        $duration = $this->durationMs($asset);
        $intervals = $this->intervals($lesson, $progress);
        $watched = array_sum(array_map(fn ($range) => $range[1] - $range[0], $intervals));
        $quizzes = DB::table('quizzes')->where('lesson_id', $lesson->id)->select(['id', 'title', 'pass_score'])
            ->addSelect(['best_score' => DB::table('quiz_attempts')->whereColumn('quiz_id', 'quizzes.id')
                ->where('enrollment_id', $enrollment->id)->selectRaw('MAX(score)')])->orderBy('id')->get();
        $tasks = DB::table('assignments')->where('assignments.lesson_id', $lesson->id)
            ->leftJoin('submissions', fn ($join) => AssignmentEvidence::latest($join, (string) (int) $enrollment->id))
            ->orderBy('assignments.id')->get(['assignments.id', 'assignments.title', 'assignments.kind',
                'assignments.instructions', 'assignments.due_at', 'assignments.approval_required', 'submissions.status as submission_status'])
            ->map(fn ($task) => (array) $task + ['submission_open' => $task->submission_status === 'revision_requested' || ! $task->due_at || Carbon::parse($task->due_at)->isFuture()]);
        $videoPercent = $duration ? min(100, intdiv($watched * 100, $duration)) : 0;

        return [
            'content_done' => $lesson->video_asset_id ? $videoPercent >= self::VIDEO_PERCENT : (bool) $progress?->reading_confirmed_at,
            'video_percent' => $videoPercent, 'required_video_percent' => self::VIDEO_PERCENT,
            'duration_seconds' => intdiv($duration + 999, 1000), 'pass_score' => self::PASS_SCORE,
            'quizzes' => $quizzes, 'tasks' => $tasks,
            'checks_done' => $quizzes->every(fn ($quiz) => (int) $quiz->best_score >= (int) $quiz->pass_score),
            'tasks_done' => $tasks->every(fn ($task) => in_array($task['submission_status'], $task['approval_required'] ? ['approved', 'graded'] : ['submitted', 'pending', 'pending_review', 'under_review', 'reviewed', 'approved', 'graded'], true)),
        ];
    }

    public function durationMs(?object $asset): int
    {
        if ($asset?->status !== 'ready') {
            return 0;
        }
        $upper = (int) $asset->duration_seconds * 1000;
        $precise = json_decode($asset->media_metadata ?? '{}', true)['duration_ms'] ?? null;

        return is_int($precise) && $precise > 0 && $precise <= $upper ? $precise : $upper;
    }

    public function intervals(object $lesson, ?object $progress): array
    {
        if (! $lesson->video_asset_id || ! $progress?->watched_asset_id || (int) $progress->watched_asset_id !== (int) $lesson->video_asset_id) {
            return [];
        }

        return json_decode($progress->watched_intervals ?? '[]', true, flags: JSON_THROW_ON_ERROR);
    }

    public function reconcile(object $lesson, object $enrollment): array
    {
        $row = DB::table('lesson_progress')->where('enrollment_id', $enrollment->id)->where('lesson_id', $lesson->id);
        $progress = $row->first();
        $evidence = $this->evidence($lesson, $enrollment, $progress);
        if ($progress && ! $progress->completed_at && $evidence['content_done'] && $evidence['checks_done'] && $evidence['tasks_done']) {
            $row->update(['completed_at' => now(), 'updated_at' => now()]);
            event(new AutomationOccurred('lesson.completed', "{$enrollment->id}:{$lesson->id}", $enrollment->user_id,
                ['course_id' => $lesson->course_id, 'lesson_id' => $lesson->id]));
        }
        $course = $this->learning->progress($enrollment, $lesson->course_id);
        $complete = $course['total'] > 0 && $course['completed'] === $course['total'];
        $changed = DB::table('enrollments')->where('id', $enrollment->id)->where('status', 'active')
            ->update($complete
                ? ['status' => 'completed', 'completed_at' => $enrollment->completed_at ?? now(), 'updated_at' => now()]
                : ['updated_at' => now()]);

        if ($complete && $changed) {
            event(new AutomationOccurred('course.completed', (string) $enrollment->id, $enrollment->user_id, ['course_id' => $lesson->course_id]));
        }

        return ['progress' => $course, 'completion' => $evidence];
    }
}
