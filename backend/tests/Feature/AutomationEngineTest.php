<?php

namespace Tests\Feature;

use App\Events\AutomationOccurred;
use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AutomationEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_outbox_and_provider_claim_follow_transaction_consent_and_signature_rules(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        $user = $this->account();
        $this->configureMake(200);
        DB::table('automation_scenarios')->where('key', 'welcome')->update(['enabled' => true, 'channels' => '["email","in_app"]']);
        $this->consent('email', true);
        $this->consent('in_app', true);
        DB::beginTransaction();
        event(new AutomationOccurred('student.verified', 'rolled-back', $user->id));
        DB::rollBack();
        event(new AutomationOccurred('student.verified', 'fixture-verified', $user->id));
        event(new AutomationOccurred('student.verified', 'fixture-verified', $user->id));
        $this->artisan('automation:dispatch')->assertSuccessful();
        $this->artisan('automation:dispatch')->assertSuccessful();
        $this->assertDatabaseCount('automation_events', 1);
        $this->assertDatabaseCount('delivery_logs', 2);
        $this->assertDatabaseCount('notifications', 1);
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($user): bool {
            $time = $request->header('X-F5-Timestamp')[0];
            $signature = hash_hmac('sha256', "dispatch.$time.".$request->body(), config('automation.outbound_key'));

            return $request->hasHeader('X-F5-Signature', $signature)
                && ! str_contains($request->body(), $user->email)
                && ! array_key_exists('recipient', $request->data())
                && $request['event'] === 'student.verified';
        });
        $email = DB::table('delivery_logs')->where('channel', 'email')->first();
        $message = ['delivery_id' => $email->public_id, 'attempt' => 1];
        $this->postJson('/api/v1/automation/claim', $message)->assertUnauthorized();
        $this->signed('claim', $message, -301)->assertUnauthorized();
        $this->signed('receipt', $message + ['status' => 'delivered'])->assertConflict();
        $claim = $this->signed('claim', $message)->assertOk()->assertJsonPath('data.authorized', true)
            ->assertJsonPath('data.message.address', $user->email);
        $url = $claim->json('data.message.unsubscribe_url');
        $this->signed('claim', $message)->assertJsonPath('data.authorized', false);
        $this->signed('receipt', $message + ['status' => 'sent'])->assertOk();
        $this->signed('receipt', $message + ['status' => 'delivered'])->assertOk();
        $this->signed('receipt', $message + ['status' => 'sent'])->assertOk();
        $this->assertDatabaseHas('delivery_logs', ['id' => $email->id, 'status' => 'delivered']);
        $this->postJson($url)->assertOk()->assertJsonPath('data.unsubscribed', true);
        $this->assertDatabaseHas('communication_consents', ['user_id' => $user->id, 'channel' => 'email', 'granted' => false]);
    }

    public function test_quiet_hours_retries_revocation_and_admin_controls(): void
    {
        $this->travelTo(now()->setTime(23, 0));
        $student = $this->account();
        $this->configureMake();
        Http::fakeSequence('https://hook.eu2.make.com/*')->push([], 503)->push([], 200);
        $this->consent('email', true);
        $this->getJson('/api/v1/admin/automation')->assertForbidden();
        $admin = $this->account('admin');
        $this->postJson('/api/v1/admin/automation/scenarios/welcome', [
            'enabled' => true, 'segment' => 'students', 'channels' => ['whatsapp'],
            'subject' => 'Template needs approval', 'body' => 'Welcome.',
        ])->assertUnprocessable();
        $this->postJson('/api/v1/admin/automation/scenarios/welcome', [
            'enabled' => true, 'segment' => 'students', 'channels' => ['email'],
            'subject' => 'Welcome', 'body' => 'Welcome.',
        ])->assertOk();
        event(new AutomationOccurred('student.verified', 'quiet-hours-fixture', $student->id));
        $this->artisan('automation:dispatch')->assertSuccessful();
        Http::assertNothingSent();
        $this->assertDatabaseHas('delivery_logs', ['user_id' => $student->id, 'status' => 'queued', 'failure' => 'quiet_hours']);
        $this->travel(9)->hours();
        $this->artisan('automation:dispatch')->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertDatabaseHas('delivery_logs', ['user_id' => $student->id, 'status' => 'queued', 'failure' => 'webhook_unavailable']);
        $this->artisan('automation:dispatch')->assertSuccessful();
        Http::assertSentCount(1);
        $this->travel(3)->minutes();
        $this->artisan('automation:dispatch')->assertSuccessful();
        $row = DB::table('delivery_logs')->where('user_id', $student->id)->first();
        $this->assertSame(2, (int) $row->attempts);
        $this->assertSame('waiting', $row->status);
        $this->actingAs($student, 'web');
        $this->consent('email', false);
        $this->signed('claim', ['delivery_id' => $row->public_id, 'attempt' => 2])->assertJsonPath('data.authorized', false);
        $this->assertDatabaseHas('delivery_logs', ['id' => $row->id, 'status' => 'skipped']);
        $this->actingAs($admin, 'web')->postJson('/api/v1/admin/automation/toggle', ['enabled' => false])->assertOk();
        $this->getJson('/api/v1/admin/automation')->assertJsonPath('data.enabled', false);
        $this->postJson('/api/v1/admin/automation/deliveries/'.$row->id.'/retry', ['confirm' => true])->assertConflict();
    }

    public function test_publication_and_consent_scoped_campaign_use_approved_snapshot(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        $recipient = $this->account();
        $others = $this->account();
        $this->actingAs($recipient, 'web');
        $this->consent('in_app', true, 'marketing');
        $admin = $this->account('admin');
        $scenario = ['enabled' => true, 'channels' => ['in_app'], 'segment' => 'students', 'subject' => 'Approved edition', 'body' => 'Campaign body.'];
        $this->postJson('/api/v1/admin/automation/scenarios/marketing', $scenario)->assertOk();
        $this->getJson('/api/v1/admin/automation/audience?segment=students&channel=in_app')->assertJsonPath('data.marketing_opt_ins', 1);
        $campaign = ['title' => 'December update', 'operation_key' => (string) Str::uuid(), 'confirm' => true];
        $this->postJson('/api/v1/admin/automation/campaigns', $campaign)->assertOk();
        $this->postJson('/api/v1/admin/automation/campaigns', $campaign)->assertOk();
        $this->postJson('/api/v1/admin/automation/scenarios/marketing', array_replace($scenario, ['subject' => 'Later edit']))->assertOk();
        $project = DB::table('projects')->insertGetId(['owner_id' => $admin->id, 'title' => 'Sample project', 'slug' => 'sample-project', 'description' => 'Synthetic.', 'status' => 'draft']);
        $this->postJson('/api/v1/admin/automation/publication', ['action' => 'publish_project', 'id' => $project, 'confirm' => true])->assertOk();
        $application = DB::table('project_applications')->insertGetId(['project_id' => $project, 'user_id' => $others->id, 'status' => 'submitted']);
        $this->postJson('/api/v1/admin/automation/publication', ['action' => 'select_project_applicant', 'id' => $application, 'confirm' => true])->assertOk();
        $this->postJson('/api/v1/admin/automation/publication', ['action' => 'complete_project', 'id' => $project, 'confirm' => true])->assertOk();
        $this->artisan('automation:dispatch')->assertSuccessful();
        $this->assertDatabaseCount('campaigns', 1);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', ['user_id' => $recipient->id, 'title' => 'Approved edition']);
        foreach (['project.published', 'project.selected', 'project.completed', 'campaign.requested'] as $event) {
            $this->assertDatabaseHas('automation_events', ['event_type' => $event]);
        }
    }

    public function test_resuming_a_lesson_cancels_a_pending_inactivity_reminder(): void
    {
        $this->travelTo(now()->setTime(23, 0));
        $student = $this->account();
        $this->consent('in_app', true, 'learning_recovery');
        $course = DB::table('courses')->insertGetId(['title' => 'Synthetic course', 'slug' => 'automation-course', 'summary' => 'Synthetic.',
            'status' => 'published', 'published_at' => now()->subDays(40)]);
        $module = DB::table('modules')->insertGetId(['course_id' => $course, 'title' => 'Module', 'position' => 1]);
        $lesson = DB::table('lessons')->insertGetId(['module_id' => $module, 'title' => 'Lesson', 'position' => 1]);
        DB::table('enrollments')->insert(['user_id' => $student->id, 'course_id' => $course, 'status' => 'active', 'enrolled_at' => now()->subDays(30)]);
        DB::table('course_entitlements')->insert(['user_id' => $student->id, 'course_id' => $course, 'status' => 'granted']);
        $this->artisan('automation:collect')->assertSuccessful();
        $this->artisan('automation:dispatch')->assertSuccessful();
        $this->assertDatabaseHas('automation_events', ['event_type' => 'student.inactive']);
        $this->assertDatabaseHas('delivery_logs', ['scenario' => 'inactivity', 'status' => 'queued', 'failure' => 'quiet_hours']);

        $this->travel(9)->hours();
        $this->postJson('/api/v1/student/lessons/'.$lesson.'/start')->assertOk();
        $this->artisan('automation:dispatch')->assertSuccessful();
        $this->artisan('automation:collect')->assertSuccessful();
        $this->assertDatabaseHas('automation_events', ['event_type' => 'student.returned']);
        $this->assertDatabaseHas('delivery_logs', ['scenario' => 'inactivity', 'status' => 'skipped']);
        $this->assertDatabaseCount('notifications', 0);
    }

    private function account(string $role = 'student'): User
    {
        $user = User::factory()->create();
        app(AccessControl::class)->grant($user, $role);
        $this->actingAs($user, 'web');

        return $user;
    }

    private function consent(string $channel, bool $enabled, string $purpose = 'academy_updates'): void
    {
        $this->postJson('/api/v1/account/communication', compact('channel', 'enabled', 'purpose'))->assertOk();
    }

    private function configureMake(?int $code = null): void
    {
        config(['automation.make_url' => 'https://hook.eu2.make.com/fixture',
            'automation.inbound_key' => Str::random(40), 'automation.outbound_key' => Str::random(40)]);
        Http::preventStrayRequests();
        if ($code !== null) {
            Http::fake(['https://hook.eu2.make.com/*' => Http::response([], $code)]);
        }
    }

    private function signed(string $operation, array $data, int $offset = 0)
    {
        $time = now()->timestamp + $offset;
        $body = json_encode($data, JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', "$operation.$time.$body", config('automation.inbound_key'));

        return $this->call('POST', '/api/v1/automation/'.$operation, server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_F5_TIMESTAMP' => $time, 'HTTP_X_F5_SIGNATURE' => $signature,
        ], content: $body);
    }
}
