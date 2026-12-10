<?php

namespace App\Services\Engagement;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class Outcomes
{
    public const WEEKLY = ['lesson', 'quiz', 'assignment', 'practical'];

    private const XP = ['lesson' => 10, 'quiz' => 15, 'accepted_work' => 25, 'skill' => 30, 'course' => 50];

    private const BADGES = [
        'lesson' => ['first-lesson', 'First lesson completed'],
        'quiz' => ['first-quiz', 'Knowledge check passed'],
        'accepted_work' => ['first-practical', 'First work approved'],
        'skill' => ['first-skill', 'First verified skill'],
        'course' => ['first-course', 'First course completed'],
    ];

    public function forStudent(int $student): Collection
    {
        $lessons = $this->enrollmentEvidence('lesson_progress', $student)->whereNotNull('lesson_progress.completed_at')
            ->join('lessons', 'lessons.id', '=', 'lesson_progress.lesson_id')
            ->selectRaw("'lesson' as kind, lessons.id as entity_id, enrollments.id as enrollment_id, lessons.title, lesson_progress.completed_at as occurred_at");
        $quizzes = $this->enrollmentEvidence('quiz_attempts', $student)->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
            ->whereNotNull('quiz_attempts.submitted_at')->whereColumn('quiz_attempts.score', '>=', 'quizzes.pass_score')
            ->groupBy('enrollments.id', 'quizzes.id', 'quizzes.title')
            ->selectRaw("'quiz', quizzes.id, enrollments.id, quizzes.title, MIN(COALESCE(quiz_attempts.updated_at, quiz_attempts.submitted_at))");
        $assignments = $this->enrollmentEvidence('submissions', $student)->join('assignments', 'assignments.id', '=', 'submissions.assignment_id')
            ->whereNotNull('submissions.submitted_at')->where('submissions.status', '<>', 'draft')
            ->groupBy('enrollments.id', 'assignments.id', 'assignments.title', 'assignments.kind')
            ->selectRaw("CASE WHEN assignments.kind = 'practical' THEN 'practical' ELSE 'assignment' END, assignments.id, enrollments.id, assignments.title, MIN(submissions.submitted_at)");
        $accepted = (clone $assignments)->whereIn('submissions.status', ['approved', 'graded'])
            ->select([])->selectRaw("'accepted_work', assignments.id, enrollments.id, assignments.title, MIN(submissions.updated_at)");
        $skills = DB::table('skill_evidence')->join('skills', 'skills.id', '=', 'skill_evidence.skill_id')
            ->where('skill_evidence.user_id', $student)->where('skill_evidence.level', 'verified')->whereNotNull('skill_evidence.verified_at')
            ->groupBy('skills.id', 'skills.name')->selectRaw("'skill', skills.id, 0, skills.name, MIN(skill_evidence.verified_at)");
        $courses = DB::table('enrollments')->join('courses', 'courses.id', '=', 'enrollments.course_id')
            ->where('enrollments.user_id', $student)->whereNotNull('enrollments.completed_at')
            ->selectRaw("'course', courses.id, enrollments.id, courses.title, enrollments.completed_at");

        return DB::query()->fromSub($lessons->unionAll($quizzes)->unionAll($assignments)->unionAll($accepted)->unionAll($skills)->unionAll($courses), 'outcomes')
            ->whereNotNull('occurred_at')->where('occurred_at', '<=', now())->orderBy('occurred_at')->orderBy('entity_id')->get();
    }

    public function recordRewards(int $student, Collection $outcomes): array
    {
        $existing = DB::table('xp_transactions')->where('user_id', $student)->pluck('points', 'operation_key');
        $entries = [];
        foreach ($outcomes as $outcome) {
            $points = self::XP[$outcome->kind] ?? null;
            $key = "engagement:{$student}:{$outcome->kind}:{$outcome->enrollment_id}:{$outcome->entity_id}";
            if ($points && ! $existing->has($key)) {
                $entries[] = ['user_id' => $student, 'points' => $points, 'reason' => $outcome->kind, 'operation_key' => $key, 'created_at' => $outcome->occurred_at, 'updated_at' => now()];
            }
        }
        foreach (array_chunk($entries, 200) as $batch) {
            DB::table('xp_transactions')->insert($batch);
        }
        $earned = DB::table('user_badges')->join('badges', 'badges.id', '=', 'user_badges.badge_id')
            ->where('user_badges.user_id', $student)->get(['badges.slug', 'badges.title', 'user_badges.awarded_at'])->keyBy('slug');
        foreach (self::BADGES as $kind => [$slug, $title]) {
            $first = $outcomes->firstWhere('kind', $kind);
            if ($first && ! $earned->has($slug)) {
                $badge = DB::table('badges')->where('slug', $slug)->value('id');
                DB::table('user_badges')->insert(['user_id' => $student, 'badge_id' => $badge, 'awarded_at' => $first->occurred_at]);
                $earned->put($slug, ['slug' => $slug, 'title' => $title, 'awarded_at' => $first->occurred_at]);
            }
        }

        return ['xp' => $existing->sum() + array_sum(array_column($entries, 'points')), 'badges' => $earned->sortByDesc('awarded_at')->values()];
    }

    private function enrollmentEvidence(string $table, int $student): Builder
    {
        return DB::table($table)->join('enrollments', 'enrollments.id', '=', "$table.enrollment_id")->where('enrollments.user_id', $student);
    }
}
