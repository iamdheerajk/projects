<?php

namespace App\Services\Assessment;

use App\Models\User;
use App\Services\StudentLearning;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AssignmentEvidence
{
    public function __construct(private StudentLearning $learning) {}

    public static function latest(JoinClause $join, string $enrollment): void
    {
        $join->on('submissions.assignment_id', '=', 'assignments.id')
            ->whereRaw("submissions.id = (SELECT recent.id FROM submissions AS recent WHERE recent.assignment_id = assignments.id AND recent.enrollment_id = $enrollment ORDER BY recent.attempt_number DESC LIMIT 1)");
    }

    public function entitled(User $user, int $assignment): array
    {
        $item = DB::table('assignments')->find($assignment);
        abort_unless($item, 404);
        [$lesson, $enrollment] = $this->learning->requireLesson($user, $item->lesson_id);

        return [$item, $lesson, $enrollment];
    }

    public function active(int $assignment, int $enrollment): ?object
    {
        return DB::table('submissions')->where('assignment_id', $assignment)->where('enrollment_id', $enrollment)
            ->orderByDesc('attempt_number')->first();
    }

    public function mayWork(object $assignment, ?object $submission): bool
    {
        if (in_array($submission?->status, ['revision_requested', 'draft'], true) && $submission->attempt_number > 1) {
            return true;
        }

        return $submission?->status === 'revision_requested' || ! $assignment->due_at || Carbon::parse($assignment->due_at)->isFuture();
    }

    public function criteria(?int $rubric)
    {
        return DB::table('rubric_criteria')->where('rubric_id', $rubric)->orderBy('position')->get(['id', 'name', 'max_score']);
    }

    public function skills(object $assignment)
    {
        return DB::table('skills')->where(function ($query) use ($assignment): void {
            $query->whereIn('id', DB::table('assignment_skills')->where('assignment_id', $assignment->id)->select('skill_id'));
            if ($assignment->project_id) {
                $query->orWhereIn('id', DB::table('project_skills')->where('project_id', $assignment->project_id)->select('skill_id'));
            }
        })->orderBy('name')->get(['id', 'name']);
    }

    public function submission(object $submission): array
    {
        $review = DB::table('submission_reviews')->where('submission_id', $submission->id)->latest('updated_at')->latest('id')->first();
        $files = DB::table('submission_files')->where('submission_id', $submission->id)->get(['id', 'file_name', 'size_bytes']);
        $scores = $review ? DB::table('review_scores')->where('submission_review_id', $review->id)
            ->join('rubric_criteria', 'rubric_criteria.id', '=', 'review_scores.rubric_criterion_id')
            ->orderBy('rubric_criteria.position')->get(['rubric_criterion_id', 'score', 'comment', 'name', 'max_score']) : [];

        return [
            'id' => $submission->id, 'attempt_number' => $submission->attempt_number, 'status' => $submission->status,
            'revision' => $submission->revision, 'response' => $submission->response, 'repository_url' => $submission->repository_url,
            'project_url' => $submission->project_url, 'code' => $submission->code, 'files' => $files,
            'feedback' => $review?->feedback, 'score' => $review?->score, 'scores' => $scores,
        ];
    }

    public function download(int $submission, int $file): StreamedResponse
    {
        $record = DB::table('submission_files')->where('submission_id', $submission)->find($file);
        $disk = Storage::disk('local');
        abort_unless($record && str_starts_with($record->storage_key, "assessment-evidence/$submission/") && $disk->exists($record->storage_key), 404);

        return $disk->download($record->storage_key, $record->file_name, [
            'Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
