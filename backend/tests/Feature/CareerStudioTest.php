<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CareerStudioTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = '/api/v1/admin/career-studio';

    private const LEARN = '/api/v1/student/career';

    public function test_scheduled_reel_requires_captions_and_protects_playback_and_automation_audience(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        config(['video.edge' => 'https://stream.example.test', 'video.signing_key' => str_repeat('x', 40)]);
        $admin = $this->account('admin');
        $asset = DB::table('video_assets')->insertGetId(['storage_key' => 'sources/synthetic', 'delivery' => 'hls', 'status' => 'ready',
            'duration_seconds' => 32, 'output_prefix' => 'hls/synthetic', 'media_metadata' => '{"renditions":[{"width":360,"height":640}]}']);
        $draft = ['title' => 'Interview reel', 'body' => 'Explain how you test an edge case.', 'audience' => 'career_interest',
            'category' => 'interview', 'collection' => 'Interview practice', 'position' => 2, 'video_asset_id' => $asset];
        $this->postJson(self::ADMIN.'/content', $draft)->assertUnprocessable();
        DB::table('video_assets')->where('id', $asset)->update(['media_metadata' => '{"captions":"en","renditions":[{"width":360,"height":640}]}']);
        $id = $this->postJson(self::ADMIN.'/content', $draft)->assertOk()->json('data.id');
        $this->getJson(self::ADMIN.'/content/'.$id.'/playback')->assertOk()->assertJsonPath('data.caption_language', 'en');
        $this->postJson(self::ADMIN.'/content/'.$id.'/status', ['action' => 'schedule', 'publish_at' => now()->addHour()->toISOString(), 'confirm' => true])->assertOk();
        $this->artisan('career:publish')->assertSuccessful();
        $this->assertDatabaseMissing('automation_events', ['event_type' => 'career.content.published']);
        $learner = $this->account('student');
        DB::table('student_onboarding')->insert(['user_id' => $learner->id, 'interests' => '["career"]']);
        $this->getJson(self::LEARN.'/reels/'.$id)->assertNotFound();
        $this->getJson(self::ADMIN.'/content/'.$id.'/playback')->assertForbidden();
        $outsider = $this->account('student');
        foreach ([$learner, $outsider] as $account) {
            DB::table('notification_preferences')->insert(['user_id' => $account->id, 'channel' => 'in_app', 'topic' => 'marketing', 'enabled' => true]);
        }
        DB::table('automation_scenarios')->where('key', 'career_reel')->update(['enabled' => true]);
        $this->travel(61)->minutes();
        $this->artisan('career:publish')->assertSuccessful();
        $this->artisan('career:publish')->assertSuccessful();
        $this->assertDatabaseCount('automation_events', 1);
        $this->artisan('automation:dispatch')->assertSuccessful();
        $this->assertDatabaseHas('notifications', ['user_id' => $learner->id]);
        $this->assertDatabaseMissing('notifications', ['user_id' => $outsider->id]);
        $this->getJson(self::LEARN.'/reels/'.$id.'/playback')->assertNotFound();
        $this->actingAs($learner, 'web')->getJson(self::LEARN.'/reels?collection=Interview%20practice')->assertOk()
            ->assertJsonPath('data.entries.total', 1)->assertJsonPath('data.collections.0', 'Interview practice');
        $this->getJson(self::LEARN.'/reels/'.$id.'/playback')->assertOk()->assertJsonPath('data.kind', 'hls')->assertJsonPath('data.caption_language', 'en');
        $this->postJson(self::LEARN.'/reels/'.$id.'/bookmark', ['saved' => true])->assertOk();
        $this->getJson(self::LEARN.'/reels?saved=1')->assertOk()->assertJsonPath('data.entries.total', 1);
        $this->assertDatabaseCount('career_content_bookmarks', 1);
        $this->actingAs($admin, 'web')->postJson(self::ADMIN.'/content/'.$id.'/status', ['action' => 'archive', 'confirm' => true])->assertOk();
        $this->actingAs($learner, 'web')->getJson(self::LEARN.'/reels/'.$id.'/playback')->assertNotFound();
    }

    public function test_opportunity_verification_deadline_and_private_roadmap_progress(): void
    {
        $admin = $this->account('admin');
        $opportunity = ['title' => 'Synthetic event fixture', 'description' => 'Test fixture.', 'audience' => 'all', 'kind' => 'hackathon',
            'source_name' => 'Fixture organizer', 'source_url' => 'https://example.test/fixture', 'eligibility' => 'Test attendees.',
            'deadline' => now()->addDay()->toISOString()];
        $id = $this->postJson(self::ADMIN.'/opportunities', $opportunity)->assertOk()->json('data.id');
        $status = self::ADMIN.'/opportunities/'.$id.'/status';
        $this->postJson($status, ['action' => 'publish', 'confirm' => true])->assertConflict();
        $this->postJson($status, ['action' => 'schedule', 'confirm' => true, 'publish_at' => now()->addDays(2)->toISOString()])->assertConflict();
        $this->postJson(self::ADMIN.'/opportunities/'.$id, $opportunity + ['verify_source' => true])->assertOk();
        $this->postJson($status, ['action' => 'publish', 'confirm' => true])->assertOk();
        $this->assertDatabaseHas('opportunities', ['id' => $id, 'verified_by' => $admin->id]);
        $skill = DB::table('skills')->insertGetId(['slug' => 'fixture-skill', 'name' => 'Fixture skill']);
        $roadmap = $this->postJson(self::ADMIN.'/roadmaps', ['title' => 'Fixture roadmap', 'description' => 'Skills and milestones.',
            'audience' => 'all', 'steps' => [['title' => 'Demonstrate a skill', 'instructions' => 'Collect an example.', 'kind' => 'skill', 'resource_id' => $skill]]])
            ->assertOk()->json('data.id');
        $this->postJson(self::ADMIN.'/roadmaps/'.$roadmap.'/status', ['action' => 'publish', 'confirm' => true])->assertOk();
        $learner = $this->account('student');
        $this->getJson(self::LEARN.'/opportunities?kind=hackathon')->assertOk()->assertJsonPath('data.entries.total', 1);
        $this->getJson(self::LEARN.'/opportunities/'.$id)->assertOk()->assertJsonPath('data.source_url', $opportunity['source_url']);
        $this->getJson(self::LEARN.'/guides')->assertOk()->assertJsonCount(9, 'data.starter_guides');
        $this->getJson(self::LEARN.'/guides?q=resume')->assertOk()->assertJsonCount(1, 'data.starter_guides');
        $step = $this->getJson(self::LEARN.'/roadmaps/'.$roadmap)->assertOk()->assertJsonPath('data.steps.0.href', '/student/skills/')
            ->json('data.steps.0.id');
        $this->postJson(self::LEARN.'/roadmaps/'.$roadmap.'/steps/'.$step, ['done' => true])->assertOk();
        $this->assertDatabaseHas('career_step_progress', ['user_id' => $learner->id]);
        $this->account('student');
        $this->getJson(self::LEARN.'/roadmaps/'.$roadmap)->assertOk()->assertJsonPath('data.steps.0.done', false);
        $this->travel(2)->days();
        $this->getJson(self::LEARN.'/opportunities/'.$id)->assertNotFound();
    }

    private function account(string $role): User
    {
        $user = User::factory()->create();
        app(AccessControl::class)->grant($user, $role);
        $this->actingAs($user, 'web');

        return $user;
    }
}
