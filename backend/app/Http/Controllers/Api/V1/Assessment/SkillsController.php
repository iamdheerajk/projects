<?php

namespace App\Http\Controllers\Api\V1\Assessment;

use App\Services\AdminAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SkillsController
{
    public function options(): JsonResponse
    {
        return $this->result(DB::table('skills')->orderBy('name')->limit(500)->get(['id', 'name']));
    }

    public function declare(Request $request): JsonResponse
    {
        $id = $request->validate(['skill_id' => ['required', 'integer', 'exists:skills,id']])['skill_id'];
        $user = $request->user();
        DB::transaction(function () use ($user, $id): void {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            DB::table('skill_evidence')->updateOrInsert([
                'user_id' => $user->id, 'skill_id' => $id, 'level' => 'self_declared', 'submission_id' => null,
            ], ['title' => 'Declared by learner', 'created_at' => now(), 'updated_at' => now()]);
        });

        return $this->result(['recorded' => true]);
    }

    public function projects(): JsonResponse
    {
        return $this->result(DB::table('projects')->where('hub_enabled', false)->orderBy('title')->limit(200)->get(['id', 'title'])
            ->map(fn ($project) => (array) $project + [
                'skill_ids' => DB::table('project_skills')->where('project_id', $project->id)->pluck('skill_id'),
            ]));
    }

    public function tag(Request $request, int $project, AdminAudit $audit): JsonResponse
    {
        $fields = $request->validate([
            'skill_ids' => ['present', 'array', 'list', 'max:20'], 'skill_ids.*' => ['required', 'integer', 'distinct', 'exists:skills,id'],
        ]);
        DB::transaction(function () use ($request, $project, $fields, $audit): void {
            abort_unless(DB::table('projects')->where('hub_enabled', false)->where('id', $project)->lockForUpdate()->first(), 404);
            DB::table('project_skills')->where('project_id', $project)->delete();
            foreach ($fields['skill_ids'] as $skill) {
                DB::table('project_skills')->insert(['project_id' => $project, 'skill_id' => $skill, 'created_at' => now(), 'updated_at' => now()]);
            }
            $audit->record($request->user(), 'assessment.project.skills', 'project', $project);
        });

        return $this->result(['saved' => true]);
    }

    private function result(mixed $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
