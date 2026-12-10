<?php

namespace App\Services\Engagement;

use App\Models\User;
use App\Services\StudentLearning;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class Engagement
{
    public function __construct(
        private Outcomes $outcomes,
        private StudyActivity $study,
        private Missions $missions,
        private StudentLearning $learning,
    ) {}

    public function report(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $today = $this->today($user);
            $date = $today->toDateString();
            $evidence = $this->outcomes->forStudent($user->id);
            $days = $this->byDay($evidence, $today);
            $seconds = $this->study->seconds($user, $today);
            $this->missions->reconcileRecent($user->id, $today, $days, $seconds);
            $active = $this->learning->activeEnrollments($user->id);
            $settings = DB::table('student_onboarding')->where('user_id', $user->id)->first();
            $daily = (int) ($settings->daily_minutes ?? 20);
            $weekly = (int) ($settings->weekly_outcomes ?? 3);
            $choices = $this->missions->choices((clone $active)->orderByDesc('enrollments.updated_at')->orderByDesc('enrollments.id')
                ->limit(5)->get(['enrollments.id', 'enrollments.course_id']));
            $activity = $this->activeDates($days, $seconds);
            $state = $this->state($activity, $active->min('enrollments.enrolled_at'), $evidence->contains('kind', 'course'), $today);
            $streak = $this->streak($days->keys(), $today);
            $weekStart = $today->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
            $calendar = [];
            for ($offset = 29; $offset >= 0; $offset--) {
                $day = $today->copy()->subDays($offset);
                $key = $day->toDateString();
                $counts = $days->get($key, collect())->countBy('kind');
                $calendar[] = ['date' => $key, 'label' => $day->format('D'), 'minutes' => intdiv($seconds[$key] ?? 0, 60),
                    'outcomes' => $counts->sum(), 'lessons' => $counts->get('lesson', 0), 'quizzes' => $counts->get('quiz', 0),
                    'submitted' => $counts->get('assignment', 0) + $counts->get('practical', 0), 'approved' => $counts->get('accepted_work', 0)];
            }

            return $this->outcomes->recordRewards($user->id, $evidence) + [
                'timezone' => $today->timezoneName, 'today' => $date, 'streak' => $streak,
                'mission' => $this->missions->today($user->id, $today, $choices, $days->get($date, collect()), $seconds[$date] ?? 0, $settings->daily_minutes ?? null),
                'weekly' => ['target' => $weekly, 'done' => $days->filter(fn ($_, $key) => $key >= $weekStart)
                    ->sum(fn ($rows) => $rows->whereIn('kind', Outcomes::WEEKLY)->count()),
                    'starts_on' => $weekStart, 'ends_on' => $today->copy()->endOfWeek(Carbon::SUNDAY)->toDateString()],
                'settings' => ['daily_minutes' => $daily, 'has_daily_goal' => isset($settings->daily_minutes), 'reminders' => $this->optedIn($user->id)],
                'calendar' => $calendar,
                'state' => $state,
                'rules' => collect(config('engagement'))->except('reminder_cooldown_days'),
                'recovery' => $this->recovery($choices, $state, $daily),
                'totals' => array_replace(array_fill_keys(['lesson', 'quiz', 'assignment', 'practical', 'accepted_work', 'skill', 'course'], 0), $evidence->countBy('kind')->all()),
                'milestones' => $evidence->whereIn('kind', ['skill', 'course'])->reverse()->take(12)->values()
                    ->map(fn ($row) => ['kind' => $row->kind, 'title' => $row->title, 'date' => Carbon::parse($row->occurred_at, 'UTC')->setTimezone($today->timezone)->toDateString()]),
            ];
        }, attempts: 3);
    }

    public function preferences(User $user, array $fields): void
    {
        DB::transaction(function () use ($user, $fields): void {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $goals = array_intersect_key($fields, array_flip(['daily_minutes', 'weekly_outcomes']));
            if ($goals) {
                DB::table('student_onboarding')->upsert(
                    ['user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()] + $goals,
                    ['user_id'], array_keys($goals + ['updated_at' => now()]),
                );
            }
            if (array_key_exists('reminders', $fields) && (bool) $fields['reminders'] !== $this->optedIn($user->id)) {
                DB::table('notification_preferences')->upsert([
                    'user_id' => $user->id, 'channel' => 'in_app', 'topic' => 'learning_recovery',
                    'enabled' => (bool) $fields['reminders'], 'created_at' => now(), 'updated_at' => now(),
                ], ['user_id', 'channel', 'topic'], ['enabled', 'updated_at']);
                DB::table('communication_consents')->insert([
                    'user_id' => $user->id, 'channel' => 'in_app', 'purpose' => 'learning_recovery', 'granted' => (bool) $fields['reminders'],
                    'recorded_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }, attempts: 3);
    }

    public function sendReminder(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $user = User::query()->lockForUpdate()->find($id);
            if (! $user || $user->suspended_at || ! $user->hasVerifiedEmail() || ! $user->can('onboarding.manage-own') || ! $this->optedIn($id)) {
                return false;
            }
            $enrolled = $this->learning->activeEnrollments($id)->min('enrollments.enrolled_at');
            if (! $enrolled || DB::table('notifications')->where('user_id', $id)->where('type', 'learning_recovery')
                ->where('created_at', '>', now()->subDays(config('engagement.reminder_cooldown_days')))->exists()) {
                return false;
            }
            $today = $this->today($user);
            $activity = $this->activeDates($this->byDay($this->outcomes->forStudent($id), $today), $this->study->seconds($user, $today));
            if ($this->state($activity, $enrolled, false, $today) !== 'inactive') {
                return false;
            }

            // The cooldown and previous delivery check also cover time zone changes.
            $key = 'learning-recovery:'.$id.':'.($activity->last() ?? 'enrollment');
            $previous = DB::table('notifications')->where('user_id', $id)->where('type', 'learning_recovery')->latest('created_at')->first();
            if ($previous && (! $activity->last() || $activity->last() <= Carbon::parse($previous->created_at, 'UTC')->setTimezone($today->timezone)->toDateString())) {
                return false;
            }

            return DB::table('notifications')->insertOrIgnore([
                'user_id' => $id, 'operation_key' => $key, 'type' => 'learning_recovery',
                'title' => 'Pick up where you left off',
                'body' => 'When you’re ready, open Learning progress for a next step, a shorter task, or help from a mentor.',
                'created_at' => now(), 'updated_at' => now(),
            ]) === 1;
        }, attempts: 3);
    }

    private function today(User $user): Carbon
    {
        return now($user->profile?->timezone ?? 'UTC')->startOfDay();
    }

    private function optedIn(int $id): bool
    {
        return (bool) DB::table('notification_preferences')->where('user_id', $id)
            ->where('channel', 'in_app')->where('topic', 'learning_recovery')->value('enabled');
    }

    private function byDay(Collection $evidence, Carbon $today): Collection
    {
        return $evidence->groupBy(fn ($row) => Carbon::parse($row->occurred_at, 'UTC')->setTimezone($today->timezone)->toDateString());
    }

    private function activeDates(Collection $days, array $seconds): Collection
    {
        $observed = array_filter($seconds, fn ($value) => $value >= config('engagement.study_minutes') * 60);

        return $days->keys()->merge(array_keys($observed))->unique()->sort()->values();
    }

    private function streak(Collection $dates, Carbon $today): array
    {
        $current = 0;
        $longest = 0;
        $last = null;
        foreach ($dates->sort() as $date) {
            $previous = Carbon::parse($date, $today->timezone)->subDay()->toDateString();
            $current = $last === $previous ? $current + 1 : 1;
            $longest = max($longest, $current);
            $last = $date;
        }

        return ['current' => $last && $last >= $today->copy()->subDay()->toDateString() ? $current : 0, 'longest' => $longest];
    }

    private function state(Collection $activity, ?string $enrolled, bool $completed, Carbon $today): string
    {
        if (! $enrolled) {
            return $completed ? 'course_completed' : 'not_enrolled';
        }
        $enrolledOn = Carbon::parse($enrolled, 'UTC')->setTimezone($today->timezone)->toDateString();
        $activity = $activity->filter(fn ($date) => $date >= $enrolledOn)->values();
        $last = $activity->last() ?? $enrolledOn;
        $cutoff = fn ($days) => $today->copy()->subDays($days)->toDateString();
        $inactive = config('engagement.inactive_days');
        $returnedSince = $cutoff(config('engagement.returning_days') - 1);
        $before = $enrolledOn;
        foreach ($activity as $date) {
            if ($date >= $returnedSince && $before <= Carbon::parse($date, $today->timezone)->subDays($inactive)->toDateString()) {
                return 'returning_learner';
            }
            $before = $date;
        }

        return match (true) {
            $last <= $cutoff($inactive) => 'inactive',
            $last <= $cutoff(min($inactive - 1, config('engagement.falling_behind_days'))) => 'falling_behind',
            $activity->filter(fn ($date) => $date >= $cutoff(6))->count() >= config('engagement.regular_days') => 'learning_regularly',
            $enrolledOn >= $cutoff(config('engagement.new_days') - 1) => 'newly_enrolled',
            default => 'active',
        };
    }

    private function recovery(array $choices, string $state, int $daily): array
    {
        $actions = [];
        if (isset($choices['revision'])) {
            $actions[] = ['kind' => 'revision', 'lesson_id' => $choices['revision']->id, 'assignment_id' => $choices['revision']->assignment_id, 'title' => 'Review feedback and revise your submission'];
        }
        $lesson = $choices['study'] ?? null;
        if ($lesson && in_array($state, ['falling_behind', 'inactive', 'returning_learner'], true)) {
            $actions[] = ['kind' => 'resume', 'lesson_id' => $lesson->id, 'title' => 'Continue '.$lesson->title];
            $short = $choices['short'] ?? $lesson;
            $actions[] = ['kind' => 'short', 'lesson_id' => $short->id, 'title' => isset($choices['short']) ? 'Try a short lesson' : 'Try five minutes of study'];
            if ($daily > 5) {
                $minutes = max(5, $daily - 5);
                $actions[] = ['kind' => 'goal', 'minutes' => $minutes, 'title' => "Set a {$minutes}-minute daily goal"];
            }
            $actions[] = ['kind' => 'mentor', 'lesson_id' => $lesson->id, 'title' => 'Ask a mentor for help'];
        }

        return $actions;
    }
}
