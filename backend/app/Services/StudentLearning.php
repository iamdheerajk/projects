<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class StudentLearning
{
    public function published(): Builder
    {
        return DB::table('courses')->where('courses.status', 'published')->where('courses.published_at', '<=', now());
    }

    public function access(int $user, int $course): ?object
    {
        return DB::table('course_entitlements')->where('user_id', $user)->where('course_id', $course)
            ->where('status', 'granted')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->first();
    }

    public function enrollment(int $user, int $course): ?object
    {
        return DB::table('enrollments')->where('user_id', $user)->where('course_id', $course)
            ->whereIn('status', ['active', 'completed'])->first();
    }

    public function activeEnrollments(int $user): Builder
    {
        return DB::table('enrollments')->join('courses', 'courses.id', '=', 'enrollments.course_id')
            ->where('enrollments.user_id', $user)->where('enrollments.status', 'active')
            ->whereIn('courses.id', DB::table('course_entitlements')->where('user_id', $user)->where('status', 'granted')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->select('course_id'))
            ->where('courses.status', 'published')->where('courses.published_at', '<=', now());
    }

    public function lessons(int $course): Builder
    {
        return DB::table('lessons')->join('modules', 'modules.id', '=', 'lessons.module_id')
            ->where('modules.course_id', $course)->orderBy('modules.position')->orderBy('lessons.position');
    }

    public function progress(?object $enrollment, int $course): array
    {
        $ids = $this->lessons($course)->pluck('lessons.id');
        $progress = $enrollment ? DB::table('lesson_progress')->where('enrollment_id', $enrollment->id)->whereIn('lesson_id', $ids)->get() : collect();
        $completed = $progress->whereNotNull('completed_at')->pluck('lesson_id');
        $last = $progress->whereNull('completed_at')->sortByDesc('updated_at')->first();
        $next = $last?->lesson_id ?? $ids->diff($completed)->first() ?? $ids->last();

        return [
            'completed' => $completed->count(), 'total' => $ids->count(),
            'resume_lesson_id' => $next, 'started' => $progress->isNotEmpty(), 'completed_ids' => $completed->values(),
        ];
    }

    public function requireLesson(User $user, int $lesson): array
    {
        $row = DB::table('lessons')->join('modules', 'modules.id', '=', 'lessons.module_id')
            ->where('lessons.id', $lesson)->first(['lessons.*', 'modules.course_id']);
        abort_unless($row && $this->published()->where('courses.id', $row->course_id)->exists(), 404);
        $enrollment = $this->enrollment($user->id, $row->course_id);
        abort_unless($enrollment && $this->access($user->id, $row->course_id), 403);

        return [$row, $enrollment];
    }

    public function cards()
    {
        return $this->published()->select('courses.id', 'courses.slug', 'courses.title', 'courses.summary', 'courses.difficulty',
            'courses.duration_minutes', 'courses.price', 'courses.currency', 'courses.thumbnail_url');
    }

    public function recommendations(User $user)
    {
        $interests = json_decode(DB::table('student_onboarding')->where('user_id', $user->id)->value('interests') ?? '[]', true) ?: [];
        $categories = array_intersect_key([
            'web' => 'web-development', 'programming' => 'programming', 'design' => 'design',
            'developer-tools' => 'developer-tools', 'projects' => 'projects', 'career' => 'career',
        ], array_flip($interests));
        $eligible = $this->cards()->whereNotIn('courses.id', DB::table('enrollments')->where('user_id', $user->id)
            ->whereIn('status', ['active', 'completed'])->select('course_id'));
        $matched = collect();
        if ($categories !== []) {
            $matched = (clone $eligible)->whereIn('courses.id', DB::table('course_categories')
                ->join('categories', 'categories.id', '=', 'course_categories.category_id')
                ->whereIn('categories.slug', $categories)->select('course_categories.course_id'))
                ->orderByDesc('published_at')->orderByDesc('courses.id')->limit(4)->get();
        }

        return $matched->concat($eligible->whereNotIn('courses.id', $matched->pluck('id'))
            ->orderByDesc('published_at')->orderByDesc('courses.id')->limit(4 - $matched->count())->get())->values();
    }

    public function libraryEntry(int $user, object $entry): array
    {
        return (array) $entry + [
            'has_access' => $this->access($user, $entry->course_id) !== null &&
                $this->published()->where('courses.id', $entry->course_id)->exists(),
            'progress' => $this->progress($entry, $entry->course_id),
        ];
    }
}
