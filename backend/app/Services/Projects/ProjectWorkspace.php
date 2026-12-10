<?php

namespace App\Services\Projects;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ProjectWorkspace
{
    public function __construct(private ProjectHub $hub) {}

    public function visibleTeams(User $user, object $project): Builder
    {
        $teams = $this->hub->teams($project->id);
        if (! $this->hub->manage($user, $project)) {
            abort_unless($user->can('onboarding.manage-own'), 404);
            $teams->whereIn('id', $this->hub->members($project->id)->where('project_members.user_id', $user->id)->select('project_members.project_team_id'));
        }

        return $teams;
    }

    public function tasks(User $user, object $project): Builder
    {
        return DB::table('project_tasks')->whereIn('project_team_id', $this->visibleTeams($user, $project)->select('id'));
    }

    public function show(User $user, object $project): array
    {
        $manage = $this->hub->manage($user, $project);
        $teams = $this->visibleTeams($user, $project)->orderBy('id')->get();
        abort_unless($manage || $teams->isNotEmpty(), 404);
        $tasks = $this->tasks($user, $project)->orderBy('due_at')->orderBy('id')->get();
        $deliverables = DB::table('project_deliverables')->whereIn('project_task_id', $tasks->pluck('id'))
            ->latest('id')->get(['id', 'project_task_id', 'submitter_id', 'body', 'submission_url', 'status', 'created_at']);
        $files = DB::table('project_attachments')->whereIn('project_deliverable_id', $deliverables->pluck('id'))
            ->get(['id', 'project_deliverable_id', 'name'])->groupBy('project_deliverable_id');
        $reviews = DB::table('project_reviews')->whereIn('project_deliverable_id', $deliverables->pluck('id'))
            ->get(['project_deliverable_id', 'feedback', 'score', 'created_at'])->keyBy('project_deliverable_id');
        $evidence = DB::table('project_portfolio_evidence')->whereIn('project_deliverable_id', $deliverables->pluck('id'))->pluck('portfolio_item_id', 'project_deliverable_id');
        $comments = DB::table('project_comments')->join('users', 'users.id', '=', 'project_comments.user_id')
            ->whereIn('project_task_id', $tasks->pluck('id'))->orderBy('project_comments.id')
            ->get(['project_comments.id', 'project_task_id', 'users.name', 'project_comments.body', 'project_comments.created_at']);
        $members = $this->hub->members($project->id)->whereIn('project_team_id', $teams->pluck('id'))->join('users', 'users.id', '=', 'project_members.user_id')
            ->orderBy('users.name')->get(['project_members.id', 'project_members.user_id', 'users.name', 'project_team_id', 'project_members.role']);
        $applications = $manage ? DB::table('project_applications')->where('project_id', $project->id)->join('users', 'users.id', '=', 'project_applications.user_id')
            ->latest('project_applications.id')->get(['project_applications.id', 'project_applications.user_id', 'users.name', 'project_applications.status',
                'cover_note', 'portfolio_url', 'skill_match', 'terms_accepted_at'])
            ->map(fn ($row) => array_replace((array) $row, ['skill_match' => json_decode($row->skill_match ?? '[]', true)])) : [];
        $payments = DB::table('project_payments')->where('project_id', $project->id)
            ->when(! $manage, fn ($q) => $q->where('payee_id', $user->id))->latest('id')
            ->get(['id', 'payee_id', 'project_milestone_id', 'amount', 'currency', 'status', 'reference', 'created_at']);
        $disputes = DB::table('project_disputes')->where('project_id', $project->id)
            ->when(! $manage, fn ($q) => $q->where('opened_by_id', $user->id))->latest('id')
            ->get(['id', 'opened_by_id', 'reason', 'status', 'resolution', 'created_at', 'resolved_at']);

        return [
            'manage' => $manage, 'viewer_id' => $user->id, 'teams' => $teams, 'members' => $members, 'tasks' => $tasks,
            'applications' => $applications, 'payments' => $payments, 'disputes' => $disputes, 'comments' => $comments,
            'deliverables' => $deliverables->map(fn ($row) => (array) $row + [
                'attachments' => $files->get($row->id, []), 'review' => $reviews->get($row->id), 'portfolio_item_id' => $evidence->get($row->id),
            ]),
        ];
    }
}
