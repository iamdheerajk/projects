<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_ignores_elevated_role_input_and_requires_signed_verification(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/account/register', [
            'name' => 'Synthetic learner', 'email' => 'student@example.test',
            'password' => 'fixture password 42', 'terms' => true, 'role' => 'super-admin',
        ])->assertCreated();

        $user = User::query()->where('email', 'student@example.test')->firstOrFail();
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->postJson('/api/v1/auth/tokens', ['email' => $user->email, 'password' => 'fixture password 42', 'device_name' => 'Fixture'])->assertForbidden();
        $this->getJson('/api/v1/account/settings')->assertForbidden();
        $this->getJson('/api/v1/auth/verify/'.$user->id.'/'.sha1($user->email))->assertForbidden();

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinute(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.verified', true);
        $this->getJson($url)->assertOk();
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'auth.email_verified')->count());
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->actingAs($user->fresh(), 'web')->getJson('/api/v1/account/access/admin')->assertForbidden();
        $this->getJson('/api/v1/account/access/student')->assertOk();
    }

    public function test_workspace_access_is_denied_by_default_and_respects_role_expiry(): void
    {
        $this->getJson('/api/v1/account/access/admin')->assertUnauthorized();
        $admin = User::factory()->create();
        app(AccessControl::class)->grant($admin, 'admin');
        $this->actingAs($admin, 'web')->getJson('/api/v1/account/access/admin')->assertOk();
        $this->getJson('/api/v1/account/access/instructor')->assertForbidden();
        DB::table('user_roles')->where('user_id', $admin->id)->update(['expires_at' => now()->subMinute()]);
        $this->getJson('/api/v1/account/access/admin')->assertForbidden();

        $this->actingAs(User::factory()->create(), 'web')->postJson('/api/v1/account/onboarding', [])->assertForbidden();
    }

    public function test_onboarding_steps_can_be_skipped_and_profile_is_owned(): void
    {
        $student = User::factory()->create();
        $other = User::factory()->create();
        app(AccessControl::class)->grant($student, 'student');
        $this->actingAs($student, 'web')->postJson('/api/v1/account/onboarding', [])
            ->assertOk()->assertJsonPath('data.onboarding.completed', true);
        $this->postJson('/api/v1/account/onboarding', ['daily_minutes' => 1000])->assertUnprocessable();
        $this->postJson('/api/v1/account/onboarding', ['interests' => ['web'], 'daily_minutes' => 20])->assertOk();
        $this->postJson('/api/v1/account/profile', [
            'display_name' => 'My name', 'timezone' => 'Asia/Kolkata', 'locale' => 'en', 'user_id' => $other->id,
        ])->assertOk();
        $this->assertDatabaseHas('profiles', ['user_id' => $student->id, 'display_name' => 'My name']);
        $this->assertDatabaseMissing('profiles', ['user_id' => $other->id]);
        $this->getJson('/api/v1/account/settings')->assertJsonPath('data.onboarding.daily_minutes', 20);
    }

    public function test_recovery_is_generic_single_use_and_invalidates_tokens_and_old_sessions(): void
    {
        config(['academy.web_url' => 'https://academy.example.test']);
        Notification::fake();
        $user = User::factory()->create();
        $user->createToken('Fixture', ['profile:read'], now()->addDay());
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'unknown@example.test'])
            ->assertAccepted()->assertExactJson(['data' => ['received' => true]]);
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])
            ->assertAccepted()->assertExactJson(['data' => ['received' => true]]);
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token, $user) {
            $token = $notification->token;
            $this->assertStringContainsString('/reset-password/#token=', $notification->toMail($user)->actionUrl);

            return true;
        });
        $payload = ['email' => $user->email, 'token' => $token,
            'password' => 'new synthetic password 42', 'password_confirmation' => 'new synthetic password 42'];
        $this->postJson('/api/v1/auth/reset-password', $payload)->assertOk();
        $this->postJson('/api/v1/auth/reset-password', $payload)->assertUnprocessable();
        $user->refresh();
        $this->assertTrue(Hash::check($payload['password'], $user->password));
        $this->assertSame(1, $user->credential_epoch);
        $this->assertSame(0, $user->tokens()->count());
        $this->actingAs($user, 'web')->withSession(['credential_epoch' => 0])
            ->getJson('/api/v1/account/settings')->assertUnauthorized();
        $this->postJson('/api/v1/account/login', ['email' => $user->email, 'password' => $payload['password']])->assertOk();
        $this->getJson('/api/v1/account/settings')->assertOk();
    }
}
