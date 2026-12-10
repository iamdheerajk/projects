<?php

namespace App\Http\Controllers\Api\V1\Projects;

use App\Services\AdminAudit;
use App\Services\Projects\ProjectHub;
use App\Services\Projects\ProjectWorkspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\File;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

final class WorkspaceController
{
    public function __construct(private ProjectHub $hub, private ProjectWorkspace $workspace, private AdminAudit $audit) {}

    public function show(Request $request, int $project): JsonResponse
    {
        return $this->result($this->workspace->show($request->user(), $this->hub->project($project)));
    }

    public function taskAction(Request $request, int $project, int $task, string $action): JsonResponse
    {
        $files = [];
        try {
            $id = DB::transaction(function () use ($request, $project, $task, $action, &$files): int {
                $entry = $this->hub->project($project, true);
                $row = $this->workspace->tasks($request->user(), $entry)->find($task);
                abort_unless($row, 404);
                $manage = $this->hub->manage($request->user(), $entry);
                $member = $this->hub->members($project)->where('project_team_id', $row->project_team_id)
                    ->where('project_members.user_id', $request->user()->id)->value('project_members.id');
                if ($action === 'submit') {
                    return $this->submit($request, $entry, $row, $member, $files);
                }
                abort_unless(in_array($entry->status, [...ProjectHub::OPEN, 'in_progress'], true), 409);
                $id = match ($action) {
                    'move' => $this->move($request, $row, $manage, $member),
                    'comment' => $this->comment($request, $row),
                    'review' => $this->review($request, $row, $manage, $member),
                    default => abort(404),
                };
                $this->audit->record($request->user(), 'projects.task_'.$action, 'project_task', $row->id, ['record_id' => $id]);

                return $id;
            });
        } catch (Throwable $failure) {
            if ($files) {
                Storage::disk('local')->delete($files);
            }
            throw $failure;
        }

        return $this->result(['id' => $id]);
    }

    public function download(Request $request, int $project, int $file): StreamedResponse
    {
        $entry = $this->hub->project($project);
        $attachment = DB::table('project_attachments')->join('project_deliverables', 'project_deliverables.id', '=', 'project_attachments.project_deliverable_id')
            ->whereIn('project_deliverables.project_task_id', $this->workspace->tasks($request->user(), $entry)->select('id'))
            ->where('project_attachments.id', $file)->first(['project_attachments.storage_key', 'project_attachments.name']);
        abort_unless($attachment && Storage::disk('local')->exists($attachment->storage_key), 404);

        return Storage::disk('local')->download($attachment->storage_key, $attachment->name,
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Type' => 'application/octet-stream']);
    }

    public function dispute(Request $request, int $project): JsonResponse
    {
        $fields = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:4000']]);
        $actor = $request->user();
        $id = DB::transaction(function () use ($fields, $actor, $project): int {
            $this->hub->project($project, true);
            abort_unless($actor->can('onboarding.manage-own') && $this->hub->members($project)->where('project_members.user_id', $actor->id)->exists(), 404);
            $existing = DB::table('project_disputes')->where('project_id', $project)->where('opened_by_id', $actor->id)->where('status', 'open')->first();
            if ($existing) {
                abort_unless($existing->reason === $fields['reason'], 409, 'You already have an open dispute.');

                return $existing->id;
            }
            $id = DB::table('project_disputes')->insertGetId(['project_id' => $project, 'opened_by_id' => $actor->id,
                'reason' => $fields['reason'], 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record($actor, 'projects.dispute_opened', 'project_dispute', $id);

            return $id;
        }, attempts: 3);

        return $this->result(['id' => $id]);
    }

    private function move(Request $request, object $task, bool $manage, ?int $member): int
    {
        $fields = $request->validate(['status' => ['required', 'in:todo,in_progress']]);
        abort_unless($manage || ($member && (! $task->assignee_id || (int) $task->assignee_id === $member)), 403);
        abort_unless(in_array($task->status, ['todo', 'in_progress'], true), 409);
        $assignee = $task->assignee_id ?? ($fields['status'] === 'in_progress' ? $member : null);
        DB::table('project_tasks')->where('id', $task->id)->update(['status' => $fields['status'], 'assignee_id' => $assignee, 'updated_at' => now()]);

        return $task->id;
    }

    private function comment(Request $request, object $task): int
    {
        $fields = $request->validate(['body' => ['required', 'string', 'max:3000']]);

        return DB::table('project_comments')->insertGetId($fields + ['project_task_id' => $task->id, 'user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function submit(Request $request, object $project, object $task, ?int $member, array &$files): int
    {
        abort_unless($member && (! $task->assignee_id || (int) $task->assignee_id === $member), 403);
        $fields = $request->validate(['operation_key' => ['required', 'uuid'], 'body' => ['nullable', 'string', 'max:5000'],
            'submission_url' => ['nullable', 'url:https', 'max:500'], 'files' => ['nullable', 'array', 'max:3'],
            'files.*' => ['required', File::types(['pdf', 'txt', 'png', 'jpg', 'jpeg', 'webp'])->max(5 * 1024)],
        ]);
        $prior = DB::table('project_deliverables')->where('operation_key', $fields['operation_key'])->first();
        if ($prior) {
            abort_unless((int) $prior->project_task_id === $task->id && (int) $prior->submitter_id === $member
                && $prior->body === ($fields['body'] ?? null) && $prior->submission_url === ($fields['submission_url'] ?? null), 409);

            return $prior->id;
        }
        abort_unless(in_array($project->status, [...ProjectHub::OPEN, 'in_progress'], true) && in_array($task->status, ['todo', 'in_progress', 'revision'], true), 409);
        abort_unless(filled($fields['body'] ?? null) || filled($fields['submission_url'] ?? null) || $request->hasFile('files'), 422, 'Add a work summary, link or file.');
        $id = DB::table('project_deliverables')->insertGetId([
            'project_task_id' => $task->id, 'submitter_id' => $member, 'storage_key' => '', 'status' => 'submitted',
            'body' => $fields['body'] ?? null, 'submission_url' => $fields['submission_url'] ?? null,
            'operation_key' => $fields['operation_key'], 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($request->file('files', []) as $file) {
            $extension = strtolower($file->getClientOriginalExtension());
            abort_unless(in_array($extension, ['pdf', 'txt', 'png', 'jpg', 'jpeg', 'webp'], true), 422);
            $path = Storage::disk('local')->putFileAs("project-deliverables/$id", $file, Str::uuid().'.'.$extension);
            abort_unless($path, 503);
            $files[] = $path;
            $name = preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $file->getClientOriginalName())));
            DB::table('project_attachments')->insert(['project_deliverable_id' => $id, 'storage_key' => $path,
                'name' => Str::limit($name ?: "attachment.$extension", 180, ''), 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('project_tasks')->where('id', $task->id)->update(['status' => 'review', 'assignee_id' => $member, 'updated_at' => now()]);
        $this->audit->record($request->user(), 'projects.deliverable_submitted', 'project_deliverable', $id);

        return $id;
    }

    private function review(Request $request, object $task, bool $manage, ?int $member): int
    {
        abort_unless($manage, 403);
        $fields = $request->validate(['deliverable_id' => ['required', 'integer', 'min:1'], 'decision' => ['required', 'in:approved,revision'],
            'feedback' => ['required', 'string', 'max:4000'], 'score' => ['nullable', 'numeric', 'between:0,100']]);
        $row = DB::table('project_deliverables')->where('project_task_id', $task->id)->find($fields['deliverable_id']);
        abort_unless($row, 404);
        abort_if($member && (int) $row->submitter_id === $member, 403);
        if ($row->status === $fields['decision']) {
            $review = DB::table('project_reviews')->where('project_deliverable_id', $row->id)->first();
            abort_unless($review && (int) $review->reviewer_id === $request->user()->id && $review->feedback === $fields['feedback'], 409);

            return $row->id;
        }
        abort_unless($task->status === 'review' && $row->status === 'submitted', 409);
        DB::table('project_reviews')->insert(['project_deliverable_id' => $row->id, 'reviewer_id' => $request->user()->id,
            'feedback' => $fields['feedback'], 'score' => $fields['score'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('project_deliverables')->where('id', $row->id)->update(['status' => $fields['decision'], 'updated_at' => now()]);
        DB::table('project_tasks')->where('id', $task->id)->update(['status' => $fields['decision'], 'updated_at' => now()]);

        return $row->id;
    }

    private function result(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
