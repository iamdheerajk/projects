<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalogue_filters_and_purchase_never_grant_an_entitlement(): void
    {
        $student = $this->learner();
        [$free] = $this->course('free-course');
        [$paid, $lesson] = $this->course('paid-course', '29.90');
        $category = DB::table('categories')->insertGetId(['slug' => 'web-development', 'name' => 'Web development']);
        DB::table('course_categories')->insert(['course_id' => $paid, 'category_id' => $category]);
        DB::table('student_onboarding')->insert(['user_id' => $student->id, 'interests' => '["web"]']);

        $this->getJson('/api/v1/student/catalogue?price=paid&category=web-development&difficulty=beginner&sort=title&q=paid')
            ->assertOk()->assertJsonPath('data.courses.total', 1)
            ->assertJsonPath('data.courses.data.0.id', $paid)
            ->assertJsonPath('data.recommended.0.id', $paid);
        $this->getJson('/api/v1/student/catalogue/free-course')->assertOk()->assertJsonPath('data.action', 'enroll');
        $this->getJson('/api/v1/student/catalogue/paid-course')->assertOk()->assertJsonPath('data.action', 'purchase');
        $this->postJson('/api/v1/student/catalogue/paid-course/enroll')->assertForbidden();
        $this->postJson('/api/v1/student/catalogue/paid-course/purchase-interest')->assertAccepted();
        $this->postJson('/api/v1/student/catalogue/paid-course/purchase-interest')->assertAccepted();
        $this->assertDatabaseCount('public_enquiries', 1);
        $this->assertDatabaseMissing('course_entitlements', ['user_id' => $student->id, 'course_id' => $paid]);
        $this->getJson('/api/v1/student/lessons/'.$lesson)->assertForbidden();
        $this->assertDatabaseHas('courses', ['id' => $free]);
    }

    public function test_enrollment_resume_completion_and_dashboard_use_persisted_progress(): void
    {
        $student = $this->learner();
        [$course, $lesson] = $this->course('learning', video: true);
        $path = '/api/v1/student/lessons/'.$lesson;
        $this->postJson('/api/v1/student/catalogue/learning/enroll')->assertOk()->assertJsonPath('data.action', 'start');
        $this->postJson('/api/v1/student/catalogue/learning/enroll')->assertOk();
        $this->assertDatabaseCount('enrollments', 1);
        $this->assertDatabaseCount('entitlement_events', 1);
        Storage::fake('local');
        Storage::disk('local')->put('course-videos/fixture.mp4', str_repeat('x', 120));
        $this->get($path.'/video', ['Range' => 'bytes=0-9'])->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 0-9/120');
        $session = $this->postJson($path.'/start')->assertOk()->json('data.session_id');
        $this->postJson($path.'/start')->assertOk()->assertJsonPath('data.session_id', $session);
        $this->travel(3)->minutes();
        $this->postJson($path.'/progress', ['session_id' => $session, 'position_seconds' => 42, 'complete' => false])->assertOk();
        $this->getJson($path)->assertOk()->assertJsonPath('data.position_seconds', 42);
        $this->getJson('/api/v1/student/library?tab=in-progress')->assertOk()->assertJsonPath('data.entries.data.0.progress.resume_lesson_id', $lesson);
        $this->getJson('/api/v1/student/dashboard')->assertOk()->assertJsonPath('data.activity.today_minutes', 3)
            ->assertJsonPath('data.next.course_id', $course);
        $next = $this->postJson($path.'/start')->assertOk()->json('data.session_id');
        $this->travel(30)->seconds();
        $this->postJson($path.'/progress', ['session_id' => $next, 'position_seconds' => 60, 'intervals' => [[0, 60000]]])
            ->assertOk()->assertJsonPath('data.progress.completed', 1);
        $this->postJson($path.'/progress', ['session_id' => $session, 'position_seconds' => 0, 'complete' => false])->assertOk();
        $this->getJson($path)->assertOk()->assertJsonPath('data.position_seconds', 60);
        $this->getJson('/api/v1/student/catalogue/learning')->assertOk()->assertJsonPath('data.action', 'completed');
        $this->getJson('/api/v1/student/library?tab=completed')->assertOk()->assertJsonPath('data.entries.total', 1);
        $this->getJson('/api/v1/student/dashboard')->assertOk()->assertJsonPath('data.mission.done', true);
        $this->assertDatabaseHas('enrollments', ['user_id' => $student->id, 'status' => 'completed']);
    }

    public function test_private_content_submissions_and_read_receipts_are_scoped(): void
    {
        Storage::fake('local');
        $student = $this->learner();
        [$course, $lesson] = $this->course('protected');
        $assignment = DB::table('assignments')->insertGetId(['lesson_id' => $lesson, 'title' => 'Practical', 'instructions' => 'Write a response.', 'kind' => 'practical']);
        $resourcePath = 'courses/'.$course.'/resources/guide.txt';
        $resource = DB::table('lesson_resources')->insertGetId(['lesson_id' => $lesson, 'title' => 'Guide', 'storage_key' => $resourcePath, 'position' => 1]);
        Storage::disk('local')->put($resourcePath, 'Synthetic resource');
        $this->postJson('/api/v1/student/catalogue/protected/enroll')->assertOk();
        $this->get('/api/v1/student/lessons/'.$lesson.'/resources/'.$resource)->assertDownload();
        $this->postJson('/api/v1/student/assignments/'.$assignment.'/submit', ['response' => 'Synthetic response.'])->assertOk();
        $this->postJson('/api/v1/student/assignments/'.$assignment.'/submit', ['response' => 'Edited response.'])->assertConflict();
        $this->getJson('/api/v1/student/panels/assignments')->assertOk()->assertJsonPath('data.entries.data.0.submission_status', 'submitted');
        $notification = DB::table('notifications')->insertGetId(['user_id' => $student->id, 'type' => 'fixture', 'title' => 'Notice', 'body' => 'Synthetic.']);
        $this->learner();
        $this->getJson('/api/v1/student/lessons/'.$lesson)->assertForbidden();
        $this->postJson('/api/v1/student/assignments/'.$assignment.'/submit', ['response' => 'Other user'])->assertNotFound();
        $this->postJson('/api/v1/student/notifications/'.$notification.'/read')->assertNotFound();
        $this->actingAs($student, 'web')->postJson('/api/v1/student/notifications/'.$notification.'/read')->assertOk();
        $this->assertNotNull(DB::table('notifications')->where('id', $notification)->value('read_at'));
        DB::table('course_entitlements')->where('user_id', $student->id)->update(['expires_at' => now()->subMinute()]);
        $this->get('/api/v1/student/lessons/'.$lesson.'/resources/'.$resource)->assertForbidden();
        $this->postJson('/api/v1/student/catalogue/protected/enroll')->assertForbidden();
    }

    public function test_focus_lifecycle_and_guest_security(): void
    {
        $this->getJson('/api/v1/student/dashboard')->assertUnauthorized();
        $this->learner();
        $this->getJson('/api/v1/student/focus')->assertOk()->assertJsonPath('data.started_at', null);
        $this->postJson('/api/v1/student/focus', ['action' => 'start'])->assertOk();
        $this->postJson('/api/v1/student/focus', ['action' => 'start'])->assertOk();
        $this->assertDatabaseCount('focus_sessions', 1);
        $this->postJson('/api/v1/student/focus', ['action' => 'stop'])->assertOk()->assertJsonPath('data.started_at', null);
    }

    public function test_discussion_access_helpfulness_blocking_and_private_feedback(): void
    {
        $owner = $this->learner();
        [$course] = $this->course('community');
        $url = '/api/v1/student/community/'.$course;
        $this->getJson($url)->assertForbidden();
        $this->postJson('/api/v1/student/catalogue/community/enroll')->assertOk();
        $this->postJson($url, ['action' => 'post', 'body' => 'How can I test this?', 'category' => 'Technical question'])->assertOk();
        $post = $this->getJson($url)->assertOk()->json('data.data.0.id');
        $other = $this->learner();
        $this->postJson('/api/v1/student/catalogue/community/enroll')->assertOk();
        $this->postJson($url, ['action' => 'reply', 'id' => $post, 'body' => 'Try a unit test.'])->assertOk();
        $answer = $this->getJson($url.'?thread='.$post)->assertOk()->json('data.data.0.id');
        $this->postJson($url, ['action' => 'helpful', 'id' => $answer])->assertForbidden();
        $this->actingAs($owner, 'web')->postJson($url, ['action' => 'helpful', 'id' => $answer])->assertOk();
        $this->assertDatabaseHas('notifications', ['user_id' => $owner->id, 'title' => 'Discussion reply']);
        $this->postJson($url, ['action' => 'block', 'id' => $answer])->assertOk();
        $this->getJson($url.'?thread='.$post)->assertJsonCount(0, 'data.data');
        $this->actingAs($other, 'web')->getJson($url.'?thread='.$post)->assertNotFound();
        $this->postJson('/api/v1/community/staff', ['action' => 'feedback', 'id' => $owner->id, 'body' => 'Private'])->assertForbidden();
    }

    public function test_mentor_assignment_feedback_and_ticket_resolution(): void
    {
        $student = $this->learner();
        $ticket = $this->postJson('/api/v1/student/community/tickets', ['subject' => 'Assignment question', 'body' => 'Clarify the criteria'])->assertOk()->json('data.0.id');
        $mentor = User::factory()->create();
        $admin = User::factory()->create();
        app(AccessControl::class)->grant($mentor, 'mentor');
        app(AccessControl::class)->grant($admin, 'admin');
        $path = '/api/v1/community/staff';
        $message = ['action' => 'feedback', 'id' => $student->id, 'body' => 'Review the rubric before the next attempt.'];
        $this->actingAs($mentor, 'web')->postJson($path, $message)->assertForbidden();
        $this->actingAs($admin, 'web')->postJson($path, ['action' => 'assign', 'mentor' => $mentor->id, 'id' => $student->id])->assertOk();
        $this->postJson('/api/v1/mentor/tickets/'.$ticket.'/reply', ['reply' => 'See the rubric.'])->assertOk();
        $this->actingAs($mentor, 'web')->getJson($path)->assertOk()->assertJsonPath('data.students.0.id', $student->id)->assertDontSee($student->email);
        $this->postJson($path, $message)->assertOk();
        $this->assertDatabaseHas('notifications', ['user_id' => $student->id, 'body' => $message['body']]);
        $this->actingAs($student, 'web')->getJson('/api/v1/student/community/tickets')->assertJsonPath('data.0.status', 'answered');
    }

    private function learner(): User
    {
        $user = User::factory()->create();
        app(AccessControl::class)->grant($user, 'student');
        $this->actingAs($user, 'web');

        return $user;
    }

    private function course(string $slug, string $price = '0.00', bool $video = false): array
    {
        $course = DB::table('courses')->insertGetId([
            'title' => $slug, 'slug' => $slug, 'summary' => 'Synthetic course.', 'status' => 'published',
            'published_at' => now()->subDay(), 'price' => $price, 'currency' => 'USD',
        ]);
        $module = DB::table('modules')->insertGetId(['course_id' => $course, 'title' => 'Module', 'position' => 1]);
        $asset = $video ? DB::table('video_assets')->insertGetId(['storage_key' => 'course-videos/fixture.mp4', 'status' => 'ready', 'duration_seconds' => 60]) : null;
        $lesson = DB::table('lessons')->insertGetId(['module_id' => $module, 'title' => 'Lesson', 'position' => 1, 'body' => 'Synthetic lesson.', 'video_asset_id' => $asset]);

        return [$course, $lesson];
    }
}
