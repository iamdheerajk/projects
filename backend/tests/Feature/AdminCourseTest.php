<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use App\Services\AccessControl;
use Database\Seeders\PublicCourseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminCourseTest extends TestCase
{
    use RefreshDatabase;

    public function test_instructors_cannot_access_other_courses_or_admin_operations(): void
    {
        $instructor = $this->asRole('instructor');
        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $course = $this->postJson('/api/v1/editor/courses', $this->courseData('own-draft'))->assertCreated()->json('data.id');
        $this->assertDatabaseHas('course_instructors', ['course_id' => $course, 'instructor_id' => $instructor->id]);
        $this->postJson('/api/v1/editor/courses/'.$course, ['action' => 'pricing'])->assertForbidden();
        $this->postJson('/api/v1/editor/courses/'.$course, ['action' => 'status', 'status' => 'published'])->assertForbidden();

        $this->asRole('instructor');
        $this->getJson('/api/v1/editor/courses/'.$course)->assertForbidden();
        $this->postJson('/api/v1/editor/courses/'.$course, ['action' => 'module', 'title' => 'Hidden'])->assertForbidden();
    }

    public function test_admin_can_build_reorder_upload_publish_and_archive(): void
    {
        Storage::fake('local');
        $this->asRole('admin');
        $category = DB::table('categories')->insertGetId(['name' => 'Development', 'slug' => 'dev']);
        $id = $this->postJson('/api/v1/editor/courses', $this->courseData('new-course'))->assertCreated()->json('data.id');
        $path = '/api/v1/editor/courses/'.$id;
        $this->postJson($path, ['action' => 'status', 'status' => 'published'])->assertUnprocessable();
        $this->postJson($path, $this->courseData('new-course') + [
            'action' => 'information', 'description' => 'Build a site.', 'category_id' => $category,
            'difficulty' => 'beginner', 'outcomes' => ['Create a site.'],
        ])->assertOk();
        $module = $this->postJson($path, ['action' => 'module', 'title' => 'First module'])->assertOk()->json('data.modules.0.id');
        $this->postJson($path, ['action' => 'lesson', 'title' => 'Lesson A', 'module_id' => $module, 'body' => 'Example text.'])->assertOk();
        $lessons = $this->postJson($path, ['action' => 'lesson', 'title' => 'Lesson B', 'module_id' => $module])->assertOk()->json('data.modules.0.lessons');
        $first = $lessons[0]['id'];
        $second = $lessons[1]['id'];
        $this->postJson($path, ['action' => 'order', 'module_id' => $module, 'ids' => [$second, 999999]])->assertConflict();
        $this->postJson($path, ['action' => 'order', 'module_id' => $module, 'ids' => [$second, $first]])
            ->assertOk()->assertJsonPath('data.modules.0.lessons.0.id', $second);
        $this->postJson($path, ['action' => 'assignment', 'lesson_id' => $first, 'title' => 'Build', 'instructions' => 'Make a page.', 'kind' => 'practical'])->assertOk();
        $this->postJson($path, ['action' => 'quiz', 'lesson_id' => $first, 'title' => 'Quiz', 'questions' => [
            ['prompt' => 'Pick A', 'options' => ['A', 'B'], 'correct' => 0],
        ]])->assertOk()->assertJsonPath('data.modules.0.lessons.1.quizzes.0.title', 'Quiz');
        $this->postJson($path, ['action' => 'pricing', 'price' => '12.00', 'currency' => 'USD', 'access_days' => 90, 'certificate_eligible' => true])->assertOk();
        $upload = $this->post($path.'/resources', [
            'lesson_id' => $first, 'title' => 'Guide', 'file' => UploadedFile::fake()->createWithContent('guide.txt', 'Course guide'),
        ], ['Accept' => 'application/json'])->assertOk()->json('data.modules.0.lessons.1.lesson_resources.0.id');
        $this->get($path.'/resources/'.$upload)->assertDownload();
        $this->postJson($path, ['action' => 'status', 'status' => 'preview'])->assertOk();
        $this->getJson('/api/v1/courses/new-course')->assertNotFound();
        $this->postJson($path, ['action' => 'status', 'status' => 'published'])->assertOk();
        $this->getJson('/api/v1/courses/new-course')->assertOk()->assertJsonPath('data.access_days', 90);
        $this->postJson($path, ['action' => 'status', 'status' => 'archived'])->assertUnprocessable();
        $this->postJson($path, ['action' => 'status', 'status' => 'archived', 'confirm' => true])->assertOk();
        $this->getJson('/api/v1/courses/new-course')->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'course.resource_uploaded', 'subject_identifier' => $id]);
    }

    public function test_admin_metrics_and_records_use_persisted_data(): void
    {
        $learner = $this->asRole('student');
        $this->seed(PublicCourseSeeder::class);
        $course = Course::query()->firstOrFail();
        $this->asRole('admin');
        $this->getJson('/api/v1/admin/users?role=student&q='.$learner->email)->assertOk()->assertJsonPath('data.total', 1);
        $this->postJson('/api/v1/admin/records/enrollments', [
            'operation' => 'enroll', 'user_id' => $learner->id, 'course_id' => $course->id,
        ])->assertOk();
        $this->postJson('/api/v1/admin/records/settings', ['key' => 'APP_KEY', 'value' => 'example'])->assertUnprocessable();
        $this->postJson('/api/v1/admin/records/payments', ['operation' => 'capture'])->assertMethodNotAllowed();
        $this->getJson('/api/v1/admin/dashboard')->assertOk()->assertJsonPath('data.students', 1)
            ->assertJsonPath('data.enrollments', 1)->assertJsonPath('data.published_courses', 4);
        $this->getJson('/api/v1/admin/records/assessments')->assertOk();
    }

    public function test_role_and_account_mutations_require_privilege_and_confirmation(): void
    {
        $student = $this->asRole('student');
        $path = '/api/v1/admin/users/'.$student->id;
        $this->asRole('admin');
        $this->postJson($path, ['operation' => 'grant', 'role' => 'admin', 'confirm' => true])->assertForbidden();
        $this->postJson($path, ['operation' => 'suspend'])->assertUnprocessable();
        $this->postJson($path, ['operation' => 'suspend', 'confirm' => true])->assertOk();
        $this->assertNotNull($student->fresh()->suspended_at);
        $root = $this->asRole('super-admin');
        $this->postJson($path, ['operation' => 'restore', 'confirm' => true])->assertOk();
        $this->postJson($path, ['operation' => 'grant', 'role' => 'mentor', 'confirm' => true])->assertOk();
        $this->postJson('/api/v1/admin/users/'.$root->id, ['operation' => 'suspend', 'confirm' => true])->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.user.grant', 'subject_identifier' => (string) $student->id]);
    }

    public function test_announcements_appear_only_after_confirmed_publication(): void
    {
        $this->asRole('admin');
        $route = '/api/v1/admin/records/announcements';
        $id = $this->postJson($route, ['operation' => 'save', 'title' => 'Fixture notice', 'body' => 'Synthetic notice.'])
            ->assertOk()->json('data.id');
        $this->postJson($route, ['operation' => 'publish', 'id' => $id])->assertUnprocessable();
        $this->postJson($route, ['operation' => 'publish', 'id' => $id, 'confirm' => true])->assertOk();
        $this->asRole('student');
        $this->getJson('/api/v1/account/announcements')->assertOk()->assertJsonPath('data.0.title', 'Fixture notice');
        $this->postJson($route, ['operation' => 'archive', 'id' => $id, 'confirm' => true])->assertForbidden();
        $this->asRole('admin');
        $this->postJson($route, ['operation' => 'archive', 'id' => $id, 'confirm' => true])->assertOk();
        $this->asRole('student');
        $this->getJson('/api/v1/account/announcements')->assertOk()->assertJsonCount(0, 'data');
    }

    private function asRole(string $role): User
    {
        $user = User::factory()->create();
        app(AccessControl::class)->grant($user, $role);
        $this->actingAs($user, 'web');

        return $user;
    }

    private function courseData(string $slug): array
    {
        return ['title' => 'Fixture Course', 'slug' => $slug, 'summary' => 'Synthetic course content.'];
    }
}
