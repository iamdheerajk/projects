<?php

namespace App\Services\Career;

use App\Models\User;
use App\Services\StudentLearning;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class Library
{
    public const TABLES = ['content' => 'career_content', 'opportunities' => 'opportunities', 'roadmaps' => 'career_roadmaps'];

    public const CATEGORIES = ['resume', 'interview', 'linkedin', 'github', 'communication', 'etiquette', 'industry', 'roadmaps', 'internship', 'technical', 'productivity'];

    public const TYPES = ['internship', 'job', 'hackathon', 'workshop', 'event', 'project'];

    public const AUDIENCES = ['all', 'enrolled', 'career_interest'];

    public const RESOURCES = ['course' => 'courses', 'skill' => 'skills', 'assessment' => 'assignments', 'project' => 'projects'];

    public function audiences(User $user): array
    {
        $result = ['all'];
        if (app(StudentLearning::class)->activeEnrollments($user->id)->exists()) {
            $result[] = 'enrolled';
        }
        $interests = json_decode(DB::table('student_onboarding')->where('user_id', $user->id)->value('interests') ?? '[]', true);
        if (in_array('career', $interests ?? [], true)) {
            $result[] = 'career_interest';
        }

        return $result;
    }

    public function visible(string $group, User $user): Builder
    {
        $query = DB::table(self::TABLES[$group])->where('status', 'published')->whereIn('audience', $this->audiences($user))
            ->where(fn ($q) => $q->whereNull('publish_at')->orWhere('publish_at', '<=', now()));
        if ($group === 'opportunities') {
            $query->whereNotNull('verified_at')->whereNotNull('source_url')
                ->where(fn ($q) => $q->whereNull('deadline')->orWhere('deadline', '>', now()));
        }

        return $query;
    }

    public function reel(int $article): ?object
    {
        return DB::table('reels')->join('video_assets', 'video_assets.id', '=', 'reels.video_asset_id')
            ->where('reels.career_article_id', $article)->first('video_assets.*');
    }

    public function readyReel(?object $asset): bool
    {
        if (! $asset || $asset->status !== 'ready' || $asset->delivery !== 'hls' || $asset->duration_seconds < 1 || $asset->duration_seconds > 180) {
            return false;
        }
        $metadata = json_decode($asset->media_metadata ?? '{}', true);
        $rendition = $metadata['renditions'][0] ?? [];

        return ! empty($metadata['captions']) && isset($rendition['height'], $rendition['width']) && $rendition['height'] > $rendition['width'];
    }

    public function steps(User $user, int $roadmap): array
    {
        $done = DB::table('career_step_progress')->where('user_id', $user->id)->pluck('completed_at', 'career_roadmap_step_id');

        return DB::table('career_roadmap_steps')->where('career_roadmap_id', $roadmap)->orderBy('position')->get()
            ->map(fn ($step) => (array) $step + ['done' => $done->has($step->id), 'href' => $this->link($user, $step)])->all();
    }

    private function link(User $user, object $step): ?string
    {
        if (! $step->resource_id && isset(self::RESOURCES[$step->kind])) {
            return match ($step->kind) {
                'course' => '/student/explore/',
                'skill' => '/student/skills/',
                'assessment' => '/student/assignments/',
                'project' => '/student/projects/',
            };
        }

        return match ($step->kind) {
            'course' => ($slug = app(StudentLearning::class)->published()->where('id', $step->resource_id)->value('slug'))
                ? '/student/explore/?course='.rawurlencode($slug) : null,
            'skill' => '/student/skills/',
            'project' => DB::table('projects')->where('hub_enabled', true)->whereIn('status', ['published', 'open'])->where('id', $step->resource_id)->exists()
                ? '/student/projects/?project='.$step->resource_id : null,
            'assessment' => $this->assessmentLink($user, $step->resource_id),
            default => $step->career_article_id && $this->visible('content', $user)->where('id', $step->career_article_id)->exists()
                ? '/student/career/?view=guides&id='.$step->career_article_id : null,
        };
    }

    private function assessmentLink(User $user, ?int $id): ?string
    {
        if (! $id) {
            return null;
        }
        $row = DB::table('assignments')->join('lessons', 'lessons.id', '=', 'assignments.lesson_id')
            ->join('modules', 'modules.id', '=', 'lessons.module_id')->where('assignments.id', $id)
            ->first(['lessons.id', 'modules.course_id']);
        if (! $row) {
            return null;
        }
        $learning = app(StudentLearning::class);

        return $learning->published()->where('id', $row->course_id)->exists()
            && $learning->access($user->id, $row->course_id) && $learning->enrollment($user->id, $row->course_id)
            ? '/learn/?lesson='.$row->id.'#assignment-'.$id : null;
    }
}
