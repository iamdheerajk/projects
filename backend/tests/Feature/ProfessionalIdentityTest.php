<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProfessionalIdentityTest extends TestCase
{
    use RefreshDatabase;

    public function test_issuance_privacy_selection_and_revocation(): void
    {
        $learner = User::factory()->create();
        app(AccessControl::class)->grant($learner, 'student');
        $admin = User::factory()->create();
        app(AccessControl::class)->grant($admin, 'admin');
        $course = DB::table('courses')->insertGetId(['title' => 'Fixture course', 'slug' => 'identity-test', 'summary' => 'Fixture', 'status' => 'published', 'certificate_eligible' => true]);
        $enrollment = DB::table('enrollments')->insertGetId(['user_id' => $learner->id, 'course_id' => $course, 'status' => 'active', 'enrolled_at' => now()]);
        $skill = DB::table('skills')->insertGetId(['slug' => 'identity', 'name' => 'Evidence review']);
        DB::table('course_skills')->insert(['skill_id' => $skill, 'course_id' => $course]);
        $endpoint = '/api/v1/admin/records/certificates';
        $issue = ['operation' => 'issue', 'id' => $enrollment];
        $this->actingAs($learner, 'web')->postJson($endpoint, $issue)->assertForbidden();
        $this->actingAs($admin, 'web')->postJson($endpoint, $issue)->assertUnprocessable();
        DB::table('enrollments')->where('id', $enrollment)->update(['status' => 'completed']);
        $id = $this->postJson($endpoint, $issue)->assertOk()->json('data.id');
        $serial = DB::table('certificates')->where('id', $id)->value('serial');
        $this->postJson($endpoint, $issue)->assertOk()->assertJsonPath('data.id', $id);
        $verify = '/api/v1/certificates/'.$serial;
        $this->getJson($verify)->assertOk()->assertJsonPath('data.status', 'Valid')->assertJsonPath('data.name', $learner->name)->assertDontSee($learner->email);
        $owner = '/api/v1/student/portfolio';
        $this->actingAs($learner, 'web')->getJson('/api/v1/student/passport')->assertOk()->assertJsonPath('data.skills.0.detail', 'Learned');
        $this->getJson($owner)->assertJsonPath('data.profile', null);
        $selection = ['certificate:'.$serial];
        $public = '/api/v1/portfolios/'.$this->postJson($owner, ['published' => false, 'selection' => $selection])->assertOk()->json('data.profile.public_id');
        $this->getJson($public)->assertNotFound();
        $this->postJson($owner, ['published' => true, 'selection' => ['project:12345']])->assertUnprocessable();
        $this->postJson($owner, ['published' => true, 'selection' => [], 'linkedin' => 'https://example.org/p'])->assertUnprocessable();
        $this->postJson($owner, ['published' => true, 'selection' => $selection])->assertOk();
        $this->getJson($public)->assertOk()->assertJsonCount(1, 'data.items')->assertDontSee('Evidence review')->assertDontSee($learner->email);
        $this->actingAs($admin, 'web')->postJson($endpoint, ['operation' => 'revoke', 'id' => $id, 'confirm' => true])->assertOk();
        $this->getJson($verify)->assertJsonPath('data.status', 'Revoked');
        $this->getJson($public)->assertOk()->assertJsonCount(0, 'data.items');
        $this->actingAs($learner, 'web')->postJson($owner, ['published' => false, 'selection' => []])->assertOk();
        $this->getJson($public)->assertNotFound();
    }
}
