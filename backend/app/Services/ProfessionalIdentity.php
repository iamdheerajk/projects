<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProfessionalIdentity
{
    public function projects(): Builder
    {
        return DB::table('project_portfolio_evidence as permit')
            ->join('portfolio_items as item', 'item.id', '=', 'permit.portfolio_item_id')
            ->join('project_deliverables as work', 'work.id', '=', 'permit.project_deliverable_id')
            ->join('project_members as member', 'member.id', '=', 'work.submitter_id')
            ->join('project_teams as team', 'team.id', '=', 'member.project_team_id')
            ->join('projects as project', 'project.id', '=', 'team.project_id')
            ->where('work.status', 'approved');
    }

    public function credentials(): Builder
    {
        return DB::table('certificates')->select('serial', 'subject_title as title', 'recipient_name as name', 'issued_at', 'revoked_at');
    }

    public function exhibits(int $student): Collection
    {
        $learned = $this->learned($student)->distinct()->get(['skills.id', 'skills.name']);
        $evidence = DB::table('skill_evidence as e')->join('skills', 'skills.id', '=', 'e.skill_id')
            ->where('e.user_id', $student)->get(['skills.id', 'skills.name', 'e.level', 'e.verified_at']);
        $skills = $learned->concat($evidence)->unique('id')->map(function ($skill) use ($evidence, $learned) {
            $rows = $evidence->where('id', $skill->id);
            $level = match (true) {
                $rows->where('level', 'verified')->whereNotNull('verified_at')->isNotEmpty() => 'Verified',
                $rows->whereIn('level', ['assessed', 'verified'])->isNotEmpty() => 'Assessed',
                $learned->contains('id', $skill->id) => 'Learned',
                default => 'Self-declared',
            };

            return ['key' => 'skill:'.$skill->id, 'kind' => 'Skill', 'title' => $skill->name, 'detail' => $level];
        });
        $projects = $this->projects()->where('member.user_id', $student)->get(['item.id', 'item.title', 'item.description'])
            ->map(fn ($row) => ['key' => 'project:'.$row->id, 'kind' => 'Project evidence', 'title' => $row->title, 'detail' => $row->description]);
        $awards = DB::table('user_achievements as ua')->join('achievements as a', 'a.id', '=', 'ua.achievement_id')->where('ua.user_id', $student)
            ->get(['a.id', 'a.title', 'a.description'])->map(fn ($row) => ['key' => 'achievement:'.$row->id, 'kind' => 'Achievement', 'title' => $row->title, 'detail' => $row->description]);
        $certs = $this->credentials()->where('user_id', $student)->whereNull('revoked_at')->get()
            ->map(fn ($row) => ['key' => 'certificate:'.$row->serial, 'kind' => 'Certificate', 'title' => $row->title, 'detail' => substr($row->issued_at, 0, 10), 'serial' => $row->serial]);

        return $skills->concat($projects)->concat($awards)->concat($certs)->values();
    }

    private function learned(int $student): Builder
    {
        return DB::table('enrollments as e')->join('courses', 'courses.id', '=', 'e.course_id')
            ->join('course_skills as cs', 'cs.course_id', '=', 'courses.id')->join('skills', 'skills.id', '=', 'cs.skill_id')
            ->where('e.user_id', $student)->where('e.status', 'completed');
    }

    public function passport(int $student): array
    {
        $courses = $this->learned($student)->get(['skills.id as skill_id', 'courses.title']);
        $projects = $this->projects()->join('project_skills as ps', 'ps.project_id', '=', 'project.id')->where('member.user_id', $student)->distinct()->get(['ps.skill_id', 'project.title']);
        $evidence = DB::table('skill_evidence as e')->leftJoin('submission_reviews as r', 'r.submission_id', '=', 'e.submission_id')
            ->leftJoin('submissions as s', 's.id', '=', 'e.submission_id')->leftJoin('enrollments as en', 'en.id', '=', 's.enrollment_id')->leftJoin('courses as c', 'c.id', '=', 'en.course_id')
            ->where('e.user_id', $student)->get(['e.skill_id', 'e.title', 'e.level', 'r.score', 'r.feedback', 'c.title as course']);
        $exhibits = $this->exhibits($student);
        $skills = $exhibits->where('kind', 'Skill')->map(function ($skill) use ($courses, $projects, $evidence) {
            $id = Str::after($skill['key'], 'skill:');
            $rows = $evidence->where('skill_id', $id);

            return $skill + ['courses' => $courses->where('skill_id', $id)->pluck('title')->merge($rows->pluck('course')->filter())->unique()->values(),
                'projects' => $projects->where('skill_id', $id)->pluck('title')->values(), 'evidence' => $rows->values()];
        })->values();

        $practical = $this->projects()->where('member.user_id', $student)
            ->leftJoin('project_reviews as review', 'review.project_deliverable_id', '=', 'work.id')
            ->get(['item.title', 'item.description', 'review.feedback', 'review.score']);

        return ['skills' => $skills, 'practical' => $practical, 'completed_courses' => DB::table('enrollments')->where('user_id', $student)->where('status', 'completed')->count(),
            'verified_skills' => $skills->where('detail', 'Verified')->count(), 'approved_evidence' => $exhibits->where('kind', 'Project evidence')->count()];
    }
}
