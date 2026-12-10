<?php

namespace App\Http\Controllers\Api\V1\Projects;

use App\Events\AutomationOccurred;
use App\Models\User;
use App\Services\AdminAudit;
use App\Services\Projects\ProjectHub;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ManagementController
{
    public function __construct(private ProjectHub $hub, private AdminAudit $audit) {}

    public function change(Request $request, int $project, string $action): JsonResponse
    {
        $actor = $request->user();
        $id = DB::transaction(function () use ($request, $actor, $project, $action): int {
            $entry = $this->hub->project($project, true);
            abort_unless($this->hub->manage($actor, $entry), 404);
            $subject = match ($action) {
                'publish' => $this->publish($request, $entry),
                'close-applications' => $this->close($request, $entry),
                'complete' => $this->complete($request, $entry),
                'team' => $this->team($request, $entry),
                'application' => $this->decide($request, $entry),
                'task' => $this->task($request, $entry),
                'pay' => $this->pay($request, $entry),
                'resolve-dispute' => $this->resolve($request, $entry),
                'portfolio' => $this->portfolio($request, $entry),
                default => abort(404),
            };
            $this->audit->record($actor, 'projects.'.$action, 'project', $project, ['record_id' => $subject]);

            return $subject;
        }, attempts: 3);

        return response()->json(['data' => ['id' => $id]])->header('Cache-Control', 'no-store');
    }

    private function publish(Request $request, object $entry): int
    {
        $request->validate(['confirm' => ['accepted']]);
        $this->hub->publish($entry);

        return $entry->id;
    }

    private function complete(Request $request, object $entry): int
    {
        $request->validate(['confirm' => ['accepted']]);
        $this->hub->complete($entry);

        return $entry->id;
    }

    private function close(Request $request, object $project): int
    {
        $request->validate(['confirm' => ['accepted']]);
        abort_unless(in_array($project->status, [...ProjectHub::OPEN, 'in_progress'], true), 409);
        DB::table('projects')->where('id', $project->id)->update(['status' => 'in_progress', 'updated_at' => now()]);

        return $project->id;
    }

    private function team(Request $request, object $project): int
    {
        $this->active($project);
        $fields = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $query = $this->hub->teams($project->id)->where('name', $fields['name']);

        return $query->value('id') ?? DB::table('project_teams')->insertGetId($fields + [
            'project_id' => $project->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function decide(Request $request, object $project): int
    {
        $this->active($project);
        $fields = $request->validate(['application_id' => ['required', 'integer', 'min:1'],
            'decision' => ['required', 'in:reviewing,selected,rejected'], 'team_id' => ['required_if:decision,selected', 'nullable', 'integer', 'min:1']]);
        $application = DB::table('project_applications')->where('project_id', $project->id)->find($fields['application_id']);
        abort_unless($application, 404);
        $decision = $fields['decision'];
        if ($application->status === $decision) {
            if ($decision === 'selected') {
                abort_unless($this->hub->members($project->id)->where('project_team_id', $fields['team_id'])->where('project_members.user_id', $application->user_id)->exists(), 409);
            }

            return $application->id;
        }
        abort_unless(in_array($application->status, ['submitted', 'reviewing'], true), 409);
        if ($decision === 'selected') {
            abort_unless($this->hub->teams($project->id)->where('id', $fields['team_id'])->exists(), 404);
            $student = User::query()->find($application->user_id);
            abort_unless($student?->can('onboarding.manage-own') && $application->terms_accepted_at && $this->hub->eligible($this->hub->matches($project->id, $student->id)), 409);
            DB::table('project_members')->insert(['project_team_id' => $fields['team_id'], 'user_id' => $student->id, 'role' => 'participant',
                'created_at' => now(), 'updated_at' => now()]);
            event(new AutomationOccurred('project.selected', (string) $application->id, $student->id, ['project_id' => $project->id, 'application_id' => $application->id]));
        }
        DB::table('project_applications')->where('id', $application->id)->update(['status' => $decision, 'updated_at' => now()]);

        return $application->id;
    }

    private function task(Request $request, object $project): int
    {
        $this->active($project);
        $fields = $request->validate([
            'title' => ['required', 'string', 'max:160'], 'description' => ['required', 'string', 'max:5000'],
            'project_team_id' => ['required', 'integer', 'min:1'], 'assignee_id' => ['nullable', 'integer', 'min:1'],
            'project_milestone_id' => ['nullable', 'integer', 'min:1'], 'due_at' => ['nullable', 'date', 'before_or_equal:'.$project->due_at],
            'repository_url' => ['nullable', 'url:https', 'max:500', ProjectController::githubRule()],
            'task_id' => ['nullable', 'integer', 'min:1'],
        ]);
        abort_unless($this->hub->teams($project->id)->where('id', $fields['project_team_id'])->exists(), 404);
        if ($assignee = $fields['assignee_id'] ?? null) {
            abort_unless($this->hub->members($project->id)->where('project_team_id', $fields['project_team_id'])->where('project_members.id', $assignee)->exists(), 404);
        }
        if ($milestone = $fields['project_milestone_id'] ?? null) {
            $milestone = $this->hub->milestones($project->id)->find($milestone);
            abort_unless($milestone, 404);
            abort_if($milestone->amount_minor > 0 && ! $assignee, 422, 'Assign a participant to a paid milestone.');
            abort_if(filled($fields['due_at'] ?? null) && Carbon::parse($fields['due_at'])->gt(Carbon::parse($milestone->due_at)), 422);
            abort_if($milestone->amount_minor > 0 && DB::table('project_tasks')->where('project_milestone_id', $milestone->id)->where('assignee_id', $assignee)
                ->when(isset($fields['task_id']), fn ($q) => $q->where('id', '<>', $fields['task_id']))->exists(), 409, 'This participant already has a task for the paid milestone.');
        }
        $fields['due_at'] = isset($fields['due_at']) ? Carbon::parse($fields['due_at'])->utc() : null;
        $values = array_diff_key($fields, ['task_id' => null]) + ['assignee_id' => null, 'project_milestone_id' => null, 'repository_url' => null, 'updated_at' => now()];
        if ($id = $fields['task_id'] ?? null) {
            $row = DB::table('project_tasks')->whereIn('project_team_id', $this->hub->teams($project->id)->select('id'))->find($id);
            abort_unless($row, 404);
            abort_unless($row->status === 'todo' && ! DB::table('project_deliverables')->where('project_task_id', $id)->exists(), 409, 'Only unstarted tasks can be reassigned.');
            DB::table('project_tasks')->where('id', $id)->update($values);

            return $id;
        }

        return DB::table('project_tasks')->insertGetId($values + ['status' => 'todo', 'created_at' => now()]);
    }

    private function pay(Request $request, object $project): int
    {
        $fields = $request->validate(['task_id' => ['required', 'integer', 'min:1'],
            'reference' => ['required', 'string', 'max:140', 'regex:/^[A-Za-z0-9._:\/-]+$/D'], 'confirm' => ['accepted']]);
        $task = DB::table('project_tasks')->whereIn('project_team_id', $this->hub->teams($project->id)->select('id'))->find($fields['task_id']);
        abort_unless($task, 404);
        $milestone = $this->hub->milestones($project->id)->find($task->project_milestone_id);
        $payee = $this->hub->members($project->id)->where('project_members.id', $task->assignee_id)->value('project_members.user_id');
        abort_unless($project->currency && $payee && $milestone && $milestone->amount_minor > 0 && $task->status === 'approved', 409);
        $prior = DB::table('project_payments')->where('payee_id', $payee)->where('project_milestone_id', $milestone->id)->first();
        if ($prior) {
            abort_unless($prior->reference === $fields['reference'], 409);

            return $prior->id;
        }
        abort_if(DB::table('project_disputes')->where('project_id', $project->id)->where('opened_by_id', $payee)->where('status', 'open')->exists(),
            409, 'Resolve the participant’s open dispute first.');
        // Ignore conflicting duplicate references without changing the recorded payment.
        $written = DB::table('project_payments')->insertOrIgnore([
            'project_id' => $project->id, 'project_milestone_id' => $milestone->id, 'payee_id' => $payee,
            'amount' => sprintf('%d.%02d', intdiv($milestone->amount_minor, 100), $milestone->amount_minor % 100),
            'currency' => $project->currency, 'status' => 'paid', 'reference' => $fields['reference'], 'created_at' => now(), 'updated_at' => now(),
        ]);
        abort_unless($written, 409, 'The payment reference is already recorded.');

        return DB::table('project_payments')->where('reference', $fields['reference'])->value('id');
    }

    private function resolve(Request $request, object $project): int
    {
        $fields = $request->validate(['dispute_id' => ['required', 'integer', 'min:1'], 'resolution' => ['required', 'string', 'max:4000'], 'confirm' => ['accepted']]);
        $dispute = DB::table('project_disputes')->where('project_id', $project->id)->find($fields['dispute_id']);
        abort_unless($dispute, 404);
        abort_unless($dispute->status === 'open' || $dispute->resolution === $fields['resolution'], 409);
        DB::table('project_disputes')->where('id', $dispute->id)->where('status', 'open')->update([
            'status' => 'resolved', 'resolution' => $fields['resolution'], 'resolved_at' => now(), 'updated_at' => now(),
        ]);

        return $dispute->id;
    }

    private function portfolio(Request $request, object $project): int
    {
        $fields = $request->validate(['deliverable_id' => ['required', 'integer', 'min:1'], 'summary' => ['required', 'string', 'max:1500'],
            'permission_reference' => ['required', 'string', 'max:160'], 'confirm' => ['accepted']]);
        $row = DB::table('project_deliverables')->join('project_tasks', 'project_tasks.id', '=', 'project_deliverables.project_task_id')
            ->join('project_members', 'project_members.id', '=', 'project_deliverables.submitter_id')
            ->whereIn('project_tasks.project_team_id', $this->hub->teams($project->id)->select('id'))->where('project_deliverables.id', $fields['deliverable_id'])
            ->where('project_deliverables.status', 'approved')->first(['project_deliverables.id', 'project_tasks.title', 'project_members.user_id']);
        abort_unless($row, 404);
        $existing = DB::table('project_portfolio_evidence')->where('project_deliverable_id', $row->id)->value('portfolio_item_id');
        if ($existing) {
            return $existing;
        }
        User::query()->lockForUpdate()->findOrFail($row->user_id);
        $slug = 'project-evidence-'.$row->user_id;
        $portfolio = DB::table('portfolios')->where('slug', $slug)->where('user_id', $row->user_id)->where('visibility', 'private')->value('id')
            ?? DB::table('portfolios')->insertGetId(['user_id' => $row->user_id, 'slug' => $slug, 'title' => 'Project evidence',
                'visibility' => 'private', 'created_at' => now(), 'updated_at' => now()]);
        $item = DB::table('portfolio_items')->insertGetId(['portfolio_id' => $portfolio, 'title' => $project->title.' · '.Str::limit($row->title, 70, ''),
            'description' => $fields['summary'], 'position' => 1 + (int) DB::table('portfolio_items')->where('portfolio_id', $portfolio)->max('position'),
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('project_portfolio_evidence')->insert(['project_deliverable_id' => $row->id, 'portfolio_item_id' => $item,
            'authorized_by' => $request->user()->id, 'permission_reference' => $fields['permission_reference'], 'created_at' => now(), 'updated_at' => now()]);

        return $item;
    }

    private function active(object $project): void
    {
        abort_unless(in_array($project->status, [...ProjectHub::OPEN, 'in_progress'], true), 409);
    }
}
