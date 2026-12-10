<?php

namespace App\Services\Projects;

use App\Events\AutomationOccurred;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ProjectHub
{
    public const CATEGORIES = ['practice', 'portfolio', 'internal', 'client', 'team', 'paid'];

    public const OPEN = ['published', 'open'];

    public function manage(User $user, object $project): bool
    {
        return $user->can('portal.admin') || ($user->can('portal.projects') && (int) $project->owner_id === $user->id);
    }

    public function project(int $id, bool $lock = false): object
    {
        $query = DB::table('projects')->where('hub_enabled', true);

        return ($lock ? $query->lockForUpdate() : $query)->find($id) ?? abort(404);
    }

    public function teams(int $project): Builder
    {
        return DB::table('project_teams')->where('project_id', $project);
    }

    public function members(int $project): Builder
    {
        return DB::table('project_members')->join('project_teams', 'project_teams.id', '=', 'project_members.project_team_id')
            ->where('project_teams.project_id', $project);
    }

    public function milestones(int $project): Builder
    {
        return DB::table('project_milestones')->where('project_id', $project);
    }

    public function applicationOpen(object $project): bool
    {
        return in_array($project->status, self::OPEN, true) && $project->applications_close_at && Carbon::parse($project->applications_close_at)->isFuture();
    }

    public function matches(int $project, int $student): array
    {
        $evidence = DB::table('skill_evidence')->where('user_id', $student)
            ->whereIn('level', ['verified', 'assessed'])->get(['skill_id', 'level', 'verified_at'])->groupBy('skill_id');

        return DB::table('project_skills')->join('skills', 'skills.id', '=', 'project_skills.skill_id')->where('project_id', $project)
            ->orderBy('skills.name')->get(['skills.id', 'skills.name', 'project_skills.requires_verified'])
            ->map(function (object $skill) use ($evidence): array {
                $work = $evidence->get($skill->id, collect());
                $verified = $work->contains(fn ($row) => $row->level === 'verified' && $row->verified_at);
                $assessed = $work->contains('level', 'assessed');
                $level = $verified ? 'verified' : ($assessed ? 'assessed' : 'missing');

                return ['id' => $skill->id, 'name' => $skill->name, 'required' => (bool) $skill->requires_verified, 'level' => $level];
            })->all();
    }

    public function eligible(array $matches): bool
    {
        return ! collect($matches)->contains(fn ($skill) => $skill['required'] && $skill['level'] !== 'verified');
    }

    public function publish(object $project): void
    {
        if ($project->status === 'published') {
            return;
        }
        $milestones = $this->milestones($project->id)->get();
        abort_unless($project->status === 'draft' && Carbon::parse($project->applications_close_at)->isFuture()
            && $milestones->isNotEmpty() && (! $project->currency || $milestones->sum('amount_minor') > 0), 409,
            'Add milestones and confirm a future application deadline and compensation before publishing.');
        DB::table('projects')->where('id', $project->id)->update(['status' => 'published', 'updated_at' => now()]);
        event(new AutomationOccurred('project.published', (string) $project->id, references: ['project_id' => $project->id]));
    }

    public function complete(object $project): void
    {
        if ($project->status === 'completed') {
            return;
        }
        $tasks = DB::table('project_tasks')->whereIn('project_team_id', $this->teams($project->id)->select('id'));
        abort_unless(in_array($project->status, [...self::OPEN, 'in_progress'], true) && (clone $tasks)->exists()
            && ! (clone $tasks)->where('status', '<>', 'approved')->exists(), 409, 'Complete the assigned work before closing the project.');
        abort_if(DB::table('project_disputes')->where('project_id', $project->id)->where('status', 'open')->exists(), 409, 'Resolve open disputes first.');
        $milestones = $this->milestones($project->id)->get(['id', 'amount_minor']);
        abort_if($milestones->pluck('id')->diff((clone $tasks)->pluck('project_milestone_id'))->isNotEmpty(),
            409, 'Assign and approve work for every milestone.');
        $required = $milestones->where('amount_minor', '>', 0)->pluck('id');
        foreach ($this->members($project->id)->pluck('project_members.id') as $member) {
            abort_if($required->diff((clone $tasks)->where('assignee_id', $member)->pluck('project_milestone_id'))->isNotEmpty(),
                409, 'Every selected participant must have approved work for each paid milestone.');
        }
        DB::table('projects')->where('id', $project->id)->update(['status' => 'completed', 'updated_at' => now()]);
        event(new AutomationOccurred('project.completed', (string) $project->id, references: ['project_id' => $project->id]));
    }
}
