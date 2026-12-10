<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StudentEngagementTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/v1/student/engagement';

    public function test_rewards_and_weekly_goals_use_distinct_server_verified_evidence(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(14, 0));
        $learner = $this->learner();
        [$enrollment, $course, $lesson] = $this->enroll($learner);
        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.mission.kind', 'lesson')
            ->assertJsonPath('data.mission.lesson_id', $lesson)->assertJsonPath('data.xp', 0);
        $this->postJson('/api/v1/student/lessons/'.$lesson.'/start')->assertOk();
        $this->getJson(self::ENDPOINT)->assertJsonPath('data.xp', 0);
        DB::table('lesson_progress')->where('enrollment_id', $enrollment)->update(['completed_at' => now()]);
        DB::table('enrollments')->where('id', $enrollment)->update(['status' => 'completed', 'completed_at' => now()]);
        $quiz = DB::table('quizzes')->insertGetId(['lesson_id' => $lesson, 'title' => 'Knowledge check']);
        foreach ([1 => 60, 2 => 70, 3 => 100] as $number => $score) {
            DB::table('quiz_attempts')->insert(['quiz_id' => $quiz, 'enrollment_id' => $enrollment, 'attempt_number' => $number,
                'started_at' => now()->subMinute(), 'submitted_at' => now(), 'score' => $score]);
        }
        $assignment = DB::table('assignments')->insertGetId(['lesson_id' => $lesson, 'title' => 'Practical', 'kind' => 'practical', 'instructions' => 'Provide evidence.']);
        foreach ([1 => 'revision_requested', 2 => 'approved'] as $number => $status) {
            DB::table('submissions')->insert(['assignment_id' => $assignment, 'enrollment_id' => $enrollment, 'attempt_number' => $number,
                'status' => $status, 'submitted_at' => now(), 'updated_at' => now()]);
        }
        $skill = DB::table('skills')->insertGetId(['slug' => 'javascript', 'name' => 'JavaScript']);
        $other = DB::table('skills')->insertGetId(['slug' => 'python', 'name' => 'Python']);
        foreach ([$skill, $skill, $other] as $index => $id) {
            DB::table('skill_evidence')->insert(['skill_id' => $id, 'user_id' => $learner->id, 'title' => 'Evidence',
                'level' => $index === 2 ? 'self_declared' : 'verified', 'verified_at' => now()]);
        }

        for ($request = 0; $request < 2; $request++) {
            $this->getJson(self::ENDPOINT)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                ->assertJsonPath('data.xp', 130)->assertJsonPath('data.mission.done', true)
                ->assertJsonPath('data.weekly.done', 3)->assertJsonPath('data.state', 'course_completed')
                ->assertJsonPath('data.totals.quiz', 1)->assertJsonPath('data.totals.practical', 1)->assertJsonPath('data.totals.skill', 1)
                ->assertJsonPath('data.streak.current', 1)->assertJsonPath('data.calendar.29.approved', 1)
                ->assertJsonCount(5, 'data.badges')->assertJsonCount(2, 'data.milestones');
        }
        $this->assertDatabaseCount('xp_transactions', 5);
        $this->assertDatabaseCount('user_badges', 5);
        $this->assertDatabaseHas('student_daily_missions', ['user_id' => $learner->id, 'completed_at' => now()->toDateTimeString()]);
        $this->learner();
        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.xp', 0)->assertJsonPath('data.state', 'not_enrolled')
            ->assertJsonPath('data.mission', null)->assertJsonCount(0, 'data.milestones');
        $this->assertDatabaseHas('courses', ['id' => $course]);
    }

    public function test_calendar_uses_the_learners_week_and_deduplicates_study_minutes(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 14)->setTime(1, 30)); // Monday in UTC, Sunday in Los Angeles.
        $learner = $this->learner();
        DB::table('profiles')->insert(['user_id' => $learner->id, 'display_name' => 'Learner', 'locale' => 'en', 'timezone' => 'America/Los_Angeles']);
        [$enrollment, , $lesson] = $this->enroll($learner);
        DB::table('lesson_progress')->insert(['enrollment_id' => $enrollment, 'lesson_id' => $lesson, 'position_seconds' => 0, 'completed_at' => now()->subHours(2)]);
        foreach ([0, 5] as $offset) {
            DB::table('learning_sessions')->insert(['enrollment_id' => $enrollment, 'lesson_id' => $lesson,
                'started_at' => now()->subMinutes(30 - $offset), 'ended_at' => now()->subMinutes(20 - $offset)]);
        }
        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.today', '2026-12-13')
            ->assertJsonPath('data.weekly.starts_on', '2026-12-07')->assertJsonPath('data.weekly.done', 1)
            ->assertJsonPath('data.calendar.29.minutes', 15)->assertJsonPath('data.calendar.29.lessons', 1)
            ->assertJsonPath('data.xp', 10);
        $this->travel(7)->hours();
        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.weekly.starts_on', '2026-12-14')
            ->assertJsonPath('data.weekly.done', 0)->assertJsonPath('data.streak.current', 1);
        $this->travel(1)->day();
        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.streak.current', 0)
            ->assertJsonPath('data.streak.longest', 1)->assertJsonPath('data.xp', 10);
    }

    public function test_recovery_is_private_rule_based_and_reminders_require_explicit_consent(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(14, 0));
        $this->getJson(self::ENDPOINT)->assertUnauthorized();
        $this->learner('mentor');
        $this->getJson(self::ENDPOINT)->assertForbidden();
        $learner = $this->learner();
        [$enrollment, $course, $lesson] = $this->enroll($learner);
        DB::table('enrollments')->where('id', $enrollment)->update(['enrolled_at' => now()->subDays(30)]);
        $assignment = DB::table('assignments')->insertGetId(['lesson_id' => $lesson, 'title' => 'Practical', 'kind' => 'practical', 'instructions' => 'Revise your work.']);
        DB::table('submissions')->insert(['assignment_id' => $assignment, 'enrollment_id' => $enrollment, 'attempt_number' => 1,
            'status' => 'revision_requested', 'submitted_at' => now()->subDays(20)]);
        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.state', 'inactive')
            ->assertJsonPath('data.settings.reminders', false)->assertJsonPath('data.recovery.0.kind', 'revision')
            ->assertJsonPath('data.recovery.4.kind', 'mentor')->assertJsonPath('data.recovery.1.lesson_id', $lesson);
        $this->artisan('engagement:remind')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 0);
        $this->postJson(self::ENDPOINT.'/preferences', ['daily_minutes' => 0, 'weekly_outcomes' => 21])->assertUnprocessable();
        $this->postJson(self::ENDPOINT.'/preferences', ['reminders' => true, 'daily_minutes' => 10, 'weekly_outcomes' => 2])->assertOk();
        $this->assertDatabaseHas('student_onboarding', ['user_id' => $learner->id, 'completed_at' => null]);
        $this->artisan('engagement:remind')->assertSuccessful();
        $this->artisan('engagement:remind')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 1);
        $this->travel(15)->days();
        $this->artisan('engagement:remind')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 1);
        DB::table('learning_sessions')->insert(['enrollment_id' => $enrollment, 'lesson_id' => $lesson,
            'started_at' => now()->subMinutes(9), 'ended_at' => now()]);
        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.state', 'returning_learner')
            ->assertJsonPath('data.settings.daily_minutes', 10)->assertJsonPath('data.weekly.target', 2)
            ->assertJsonPath('data.xp', 0);
        $this->travel(15)->days();
        $this->postJson(self::ENDPOINT.'/preferences', ['reminders' => false])->assertOk();
        $this->artisan('engagement:remind')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseCount('communication_consents', 2);
        $this->assertDatabaseHas('communication_consents', ['user_id' => $learner->id, 'granted' => false]);
        $this->postJson(self::ENDPOINT.'/preferences', ['reminders' => true])->assertOk();
        DB::table('course_entitlements')->where('course_id', $course)->update(['expires_at' => now()->subSecond()]);
        $this->artisan('engagement:remind')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 1);
        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.mission', null)->assertJsonCount(0, 'data.recovery');
    }

    public function test_daily_mission_falls_back_to_study_when_work_is_unavailable(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(14, 0));
        $learner = $this->learner();
        [$enrollment, , $lesson] = $this->enroll($learner);
        $this->postJson(self::ENDPOINT.'/preferences', ['daily_minutes' => 5])->assertOk();
        $quiz = DB::table('quizzes')->insertGetId(['lesson_id' => $lesson, 'title' => 'Unavailable quiz', 'attempt_limit' => 1]);
        DB::table('questions')->insert(['quiz_id' => $quiz, 'prompt' => 'Question', 'position' => 1]);
        DB::table('quiz_attempts')->insert(['quiz_id' => $quiz, 'enrollment_id' => $enrollment, 'attempt_number' => 1,
            'started_at' => now()->subMinute(), 'submitted_at' => now(), 'score' => 20]);
        DB::table('assignments')->insert(['lesson_id' => $lesson, 'title' => 'Closed practical', 'instructions' => 'Submit work.',
            'kind' => 'practical', 'due_at' => now()->subSecond()]);
        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.state', 'newly_enrolled')
            ->assertJsonPath('data.mission.kind', 'minutes')->assertJsonPath('data.mission.done', false)
            ->assertJsonPath('data.mission.lesson_id', $lesson);
        DB::table('learning_sessions')->insert(['enrollment_id' => $enrollment, 'lesson_id' => $lesson,
            'started_at' => now()->subMinutes(5), 'ended_at' => now()]);
        $this->travel(1)->day();
        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.mission.done', false)
            ->assertJsonPath('data.weekly.done', 0)->assertJsonPath('data.xp', 0);
        $this->assertNotNull(DB::table('student_daily_missions')->where('user_id', $learner->id)
            ->where('day', '2026-12-10')->value('completed_at'));
    }

    private function learner(string $role = 'student'): User
    {
        $account = User::factory()->create();
        app(AccessControl::class)->grant($account, $role);
        $this->actingAs($account, 'web');

        return $account;
    }

    private function enroll(User $learner): array
    {
        $slug = 'engagement-course-'.$learner->id;
        $course = DB::table('courses')->insertGetId(['title' => 'Learning evidence', 'slug' => $slug, 'summary' => 'Synthetic course.',
            'status' => 'published', 'published_at' => now()->subDays(60), 'price' => '0.00', 'currency' => 'USD']);
        $module = DB::table('modules')->insertGetId(['course_id' => $course, 'title' => 'Module', 'position' => 1]);
        $lesson = DB::table('lessons')->insertGetId(['module_id' => $module, 'title' => 'Lesson', 'position' => 1, 'body' => 'Review the example.']);
        $enrollment = DB::table('enrollments')->insertGetId(['user_id' => $learner->id, 'course_id' => $course, 'enrolled_at' => now(), 'status' => 'active']);
        DB::table('course_entitlements')->insert(['user_id' => $learner->id, 'course_id' => $course, 'status' => 'granted']);

        return [$enrollment, $course, $lesson];
    }
}
