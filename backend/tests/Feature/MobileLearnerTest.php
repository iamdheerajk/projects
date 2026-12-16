<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MobileLearnerTest extends TestCase
{
    use RefreshDatabase;

    public function test_device_uses_shared_profile_and_progress_with_revocable_learner_scope(): void
    {
        $u = User::factory()->create();
        app(AccessControl::class)->grant($u, 'student');
        $old = $u->createToken('legacy', ['profile:read'], now()->addDay())->plainTextToken;
        $this->withToken($old)->getJson('/api/v1/mobile/library')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $key = $this->postJson('/api/v1/auth/tokens', ['email' => $u->email, 'password' => 'password', 'device_name' => 'Fixture'])->assertCreated()->json('data.token');
        $this->app['auth']->forgetGuards();
        $this->withToken($key);
        foreach (['library', 'orders', 'certificates', 'panels/notifications', 'career/guides', 'projects/mine'] as $path) {
            $this->getJson('/api/v1/mobile/'.$path)->assertOk();
        }
        $this->postJson('/api/v1/mobile/profile', ['display_name' => 'Mobile learner', 'locale' => 'en', 'timezone' => 'UTC'])->assertOk();
        $this->assertDatabaseHas('profiles', ['user_id' => $u->id, 'display_name' => 'Mobile learner']);
        $this->getJson('/api/v1/mobile/lessons/999/playback')->assertNotFound();
        $this->postJson('/api/v1/mobile/checkout/demo/order')->assertNotFound();
        $course = DB::table('courses')->insertGetId(['title' => 'Shared fixture', 'slug' => 'shared-fixture', 'summary' => 'Mobile test', 'status' => 'published', 'published_at' => now()->subDay()]);
        $module = DB::table('modules')->insertGetId(['course_id' => $course, 'title' => 'Module', 'position' => 1]);
        $lesson = DB::table('lessons')->insertGetId(['module_id' => $module, 'title' => 'Reading', 'body' => 'Test content', 'position' => 1]);
        $this->postJson('/api/v1/mobile/catalogue/shared-fixture/enroll')->assertOk();
        $session = $this->postJson("/api/v1/mobile/lessons/$lesson/start", ['client_key' => (string) Str::uuid()])->assertOk()->assertJsonPath('data.csrf_token', null)->json('data.session_id');
        $this->postJson("/api/v1/mobile/lessons/$lesson/progress", ['session_id' => $session, 'position_seconds' => 0, 'sequence' => 1, 'complete' => true])->assertOk();
        $this->assertDatabaseHas('enrollments', ['course_id' => $course, 'user_id' => $u->id, 'status' => 'completed']);
        $u->tokens()->delete();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/mobile/library')->assertUnauthorized();
    }
}
