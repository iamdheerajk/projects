<?php

namespace App\Http\Controllers\Api\V1\Automation;

use App\Events\AutomationOccurred;
use App\Services\AdminAudit;
use App\Services\Projects\ProjectHub;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class PublicationController
{
    public function __invoke(Request $request, AdminAudit $audit): JsonResponse
    {
        $actions = ['publish_project', 'select_project_applicant', 'complete_project', 'publish_career_content', 'publish_internship'];
        $fields = $request->validate(['action' => ['required', Rule::in($actions)], 'id' => ['required', 'integer', 'min:1'], 'confirm' => ['accepted']]);
        $id = (int) $fields['id'];
        DB::transaction(function () use ($request, $fields, $id, $audit): void {
            match ($fields['action']) {
                'publish_project' => $this->publish('projects', $id, 'project.published', ['project_id' => $id]),
                'publish_career_content' => $this->publish('career_content', $id, 'career.content.published', ['article_id' => $id]),
                'publish_internship' => $this->internship($id),
                'select_project_applicant' => $this->select($id),
                'complete_project' => $this->complete($id),
            };
            $audit->record($request->user(), 'automation.'.$fields['action'], 'publication', $id);
        }, attempts: 3);

        return response()->json(['data' => ['saved' => true]])->header('Cache-Control', 'no-store');
    }

    private function publish(string $table, int $id, string $event, array $references): void
    {
        $record = DB::table($table)->lockForUpdate()->find($id);
        abort_unless($record, 404);
        abort_if(in_array($table, ['career_content', 'opportunities'], true) && $record->studio, 409, 'Publish this entry from Career Studio.');
        if ($table === 'projects' && $record->hub_enabled) {
            app(ProjectHub::class)->publish($record);

            return;
        }
        if ($record->status === 'published') {
            return;
        }
        abort_unless($record->status === 'draft', 409);
        DB::table($table)->where('id', $id)->update(['status' => 'published', 'updated_at' => now()]);
        event(new AutomationOccurred($event, (string) $id, references: $references));
    }

    private function internship(int $id): void
    {
        $internship = DB::table('internships')->lockForUpdate()->find($id);
        abort_unless($internship, 404);
        $this->publish('opportunities', $internship->opportunity_id, 'internship.published', ['internship_id' => $id, 'opportunity_id' => $internship->opportunity_id]);
    }

    private function select(int $id): void
    {
        $candidate = DB::table('project_applications')->find($id);
        abort_unless($candidate, 404);
        $project = DB::table('projects')->lockForUpdate()->find($candidate->project_id);
        abort_if($project->hub_enabled, 409, 'Select a team through Project Hub.');
        $row = DB::table('project_applications')->lockForUpdate()->find($id);
        if ($row?->status === 'selected') {
            return;
        }
        abort_unless($row && in_array($row->status, ['submitted', 'pending', 'reviewing'], true) && in_array($project->status, ['published', 'open'], true), 409);
        DB::table('project_applications')->where('id', $id)->update(['status' => 'selected', 'updated_at' => now()]);
        event(new AutomationOccurred('project.selected', (string) $id, $row->user_id, ['project_id' => $row->project_id, 'application_id' => $id]));
    }

    private function complete(int $id): void
    {
        $project = DB::table('projects')->lockForUpdate()->find($id);
        abort_unless($project, 404);
        if ($project->hub_enabled) {
            app(ProjectHub::class)->complete($project);

            return;
        }
        if ($project->status === 'completed') {
            return;
        }
        abort_unless(in_array($project->status, ['published', 'open', 'in_progress'], true), 409);
        DB::table('projects')->where('id', $id)->update(['status' => 'completed', 'updated_at' => now()]);
        event(new AutomationOccurred('project.completed', (string) $id, references: ['project_id' => $id]));
    }
}
