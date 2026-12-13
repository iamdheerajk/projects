<?php

namespace App\Services\Automation;

use App\Models\User;
use App\Services\Career\Library;
use App\Services\Engagement\Engagement;
use App\Services\StudentLearning;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class Audience
{
    public function __construct(private StudentLearning $learning, private Engagement $engagement) {}

    public function query(string $segment, ?int $recipient = null, array $refs = [], bool $mentor = false): Builder
    {
        $accounts = User::query()->whereNotNull('email_verified_at')->whereNull('suspended_at')
            ->whereIn('users.id', DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')
                ->where('roles.slug', $mentor ? 'mentor' : 'student')
                ->where(fn ($q) => $q->whereNull('user_roles.expires_at')->orWhere('user_roles.expires_at', '>', now()))->select('user_id'));
        if ($recipient !== null) {
            $accounts->whereKey($recipient);
        }
        if ($segment === 'project_skills') {
            $accounts->whereExists(fn ($q) => $q->from('skill_evidence')->join('project_skills', 'project_skills.skill_id', '=', 'skill_evidence.skill_id')
                ->whereColumn('skill_evidence.user_id', 'users.id')->where('skill_evidence.level', 'verified')
                ->whereNotNull('skill_evidence.verified_at')->where('project_skills.project_id', $refs['project_id'] ?? 0));
        }
        if (in_array($segment, ['enrolled', 'inactive'], true)) {
            $accounts->whereExists(fn ($q) => $q->from('enrollments')->join('courses', 'courses.id', '=', 'enrollments.course_id')
                ->join('course_entitlements', function ($join): void {
                    $join->on('course_entitlements.course_id', '=', 'enrollments.course_id')->on('course_entitlements.user_id', '=', 'enrollments.user_id');
                })->whereColumn('enrollments.user_id', 'users.id')->where('enrollments.status', 'active')
                ->where('courses.status', 'published')->where('courses.published_at', '<=', now())->where('course_entitlements.status', 'granted')
                ->where(fn ($expiry) => $expiry->whereNull('course_entitlements.expires_at')->orWhere('course_entitlements.expires_at', '>', now())));
        }

        return $accounts;
    }

    public function matches(User $user, object $scenario, array $refs): bool
    {
        if (! $this->query($scenario->segment, $user->id, $refs, $scenario->key === 'mentor_escalation')->exists()) {
            return false;
        }
        if ($scenario->key === 'inactivity' || $scenario->segment === 'inactive') {
            $enrolled = $this->learning->activeEnrollments($user->id)->min('enrollments.enrolled_at');
            if (! $enrolled || ! $this->isInactive($user, $enrolled)) {
                return false;
            }
        }

        return match ($scenario->key) {
            'enrollment', 'first_lesson' => $this->learning->access($user->id, $refs['course_id']) !== null &&
                ($scenario->key !== 'first_lesson' || ! DB::table('lesson_progress')->where('enrollment_id', $refs['enrollment_id'])->exists()),
            'deadline' => $this->learning->access($user->id, $refs['course_id']) !== null &&
                DB::table('assignments')->where('id', $refs['assignment_id'])->where('due_at', $refs['due_at'])->where('due_at', '>', now())->exists() &&
                ! DB::table('submissions')->where('assignment_id', $refs['assignment_id'])->where('enrollment_id', $refs['enrollment_id'])->whereNotNull('submitted_at')->exists(),
            'mentor_escalation' => DB::table('support_tickets')->where('id', $refs['ticket_id'])->where('status', 'open')->where(fn ($q) => $q->whereNull('assignee_id')->orWhere('assignee_id', $user->id))->exists(),
            'certificate' => DB::table('certificates')->where('id', $refs['certificate_id'])->whereNull('revoked_at')->exists(),
            'career_reel' => app(Library::class)->visible('content', $user)->where('id', $refs['article_id'])->exists()
                && app(Library::class)->readyReel(app(Library::class)->reel($refs['article_id'])),
            'career_guide' => app(Library::class)->visible('content', $user)->where('id', $refs['article_id'])->exists(),
            'career_roadmap' => app(Library::class)->visible('roadmaps', $user)->where('id', $refs['roadmap_id'])->exists(),
            'project_opportunity' => DB::table('projects')->where('id', $refs['project_id'])->whereIn('status', ['published', 'open'])->exists(),
            'internship', 'career_opportunity' => app(Library::class)->visible('opportunities', $user)->where('id', $refs['opportunity_id'])->exists(),
            default => true,
        };
    }

    public function isInactive(User $student, string $enrolled): bool
    {
        if (! $this->engagement->isInactive($student, $enrolled)) {
            return false;
        }
        $since = now($student->profile?->timezone ?? 'UTC')->startOfDay()->subDays(config('engagement.inactive_days') - 1)->utc();

        return ! $this->learning->activeEnrollments($student->id)
            ->join('learning_sessions', 'learning_sessions.enrollment_id', '=', 'enrollments.id')
            ->where('learning_sessions.started_at', '>=', $since)->where('learning_sessions.started_at', '<=', now())->exists();
    }

    public function consent(int $user, string $channel, string $purpose): bool
    {
        return (bool) DB::table('notification_preferences')->where('user_id', $user)
            ->where('channel', $channel)->where('topic', $purpose)->value('enabled');
    }

    public function quietUntil(User $user): ?Carbon
    {
        $settings = DB::table('automation_contact_settings')->where('user_id', $user->id)->first(['quiet_start', 'quiet_end']);
        $start = (int) ($settings->quiet_start ?? 21);
        $end = (int) ($settings->quiet_end ?? 8);
        $now = now($user->profile?->timezone ?? 'UTC');
        $inside = $start < $end ? $now->hour >= $start && $now->hour < $end
            : $start > $end && ($now->hour >= $start || $now->hour < $end);

        return $inside
            ? $now->copy()->addDays((int) ($start > $end && $now->hour >= $start))->setTime($end, 0)->utc()
            : null;
    }

    public function address(User $user, string $channel): ?string
    {
        if ($channel === 'email') {
            return $user->email;
        }
        $value = DB::table('automation_contacts')->where('user_id', $user->id)->where('channel', $channel)->value('value');

        return $value ? Crypt::decryptString($value) : null;
    }
}
