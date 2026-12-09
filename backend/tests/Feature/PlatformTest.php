<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use App\Services\CommerceLedger;
use App\Services\EntitlementLedger;
use Database\Seeders\PhaseThreeSeeder;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlatformTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_identity_tokens_are_scoped_expiring_and_revocable(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $profile = $other->profile()->create(['display_name' => 'Example learner', 'locale' => 'en', 'timezone' => 'UTC']);

        $this->getJson('/api/v1/me')->assertUnauthorized();
        $token = $this->postJson('/api/v1/auth/tokens', [
            'email' => $owner->email, 'password' => 'password', 'device_name' => 'Test device',
        ])->assertCreated()->json('data.token');
        $this->assertNotSame($token, DB::table('personal_access_tokens')->value('token'));

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $owner->id);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/profiles/'.$profile->id)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->deleteJson('/api/v1/auth/tokens/current')->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_expired_tokens_and_tokens_without_ability_cannot_read_profiles(): void
    {
        $owner = User::factory()->create();
        $expired = $owner->createToken('Expired device', ['profile:read'], now()->subMinute());
        $otherScope = $owner->createToken('Scoped device', ['example:write'], now()->addMinute());

        $this->withToken($expired->plainTextToken)->getJson('/api/v1/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($otherScope->plainTextToken)->getJson('/api/v1/me')->assertForbidden();
    }

    public function test_catalogue_requires_publication_and_enforces_pagination_bounds(): void
    {
        $this->seed(PhaseThreeSeeder::class);
        $this->seed(PhaseThreeSeeder::class);
        DB::table('courses')->insert(['slug' => 'draft', 'title' => 'Hidden', 'summary' => 'Draft', 'status' => 'draft']);

        $this->getJson('/api/v1/learning/courses?per_page=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/learning/courses?per_page=999')->assertUnprocessable();
    }

    public function test_enrollment_foreign_keys_and_uniqueness(): void
    {
        $this->seed(PhaseThreeSeeder::class);
        $row = ['user_id' => User::factory()->create()->id, 'course_id' => Course::firstOrFail()->id, 'status' => 'active', 'enrolled_at' => now()];
        DB::table('enrollments')->insert($row);

        try {
            DB::table('enrollments')->insert(array_replace($row, ['course_id' => 999999]));
            $this->fail('Expected a foreign-key violation.');
        } catch (QueryException $exception) {
            $this->assertNotEmpty($exception->errorInfo);
        }

        $this->expectException(QueryException::class);
        DB::table('enrollments')->insert($row);
    }

    public function test_capture_and_refund_retries_keep_balances_consistent(): void
    {
        $order = DB::table('orders')->insertGetId([
            'user_id' => User::factory()->create()->id, 'status' => 'pending', 'currency' => 'USD', 'total' => '100.40',
        ]);
        $ledger = new CommerceLedger;
        $payment = $ledger->capture($order, 'test', 'payment-1', '100.40', 'USD');
        $this->assertSame($payment, $ledger->capture($order, 'test', 'payment-1', '100.40', 'USD'));
        $refund = $ledger->refund($payment, 'refund-1', '2.30');
        $this->assertSame($refund, $ledger->refund($payment, 'refund-1', '2.30'));
        $ledger->refund($payment, 'refund-2', '98.10');
        $this->assertDatabaseHas('orders', ['id' => $order, 'status' => 'refunded']);
        $this->assertDatabaseCount('refunds', 2);

        $this->expectException(DomainException::class);
        $ledger->refund($payment, 'excess', '0.01');
    }

    public function test_entitlement_changes_keep_the_original_audit_entry_on_retry(): void
    {
        $this->seed(PhaseThreeSeeder::class);
        $user = User::factory()->create()->id;
        $course = Course::firstOrFail()->id;
        $ledger = new EntitlementLedger;
        $id = $ledger->change($user, $course, 'granted', 'first', 'fixture');
        $ledger->change($user, $course, 'revoked', 'second', 'fixture');
        $this->assertSame($id, $ledger->change($user, $course, 'granted', 'first', 'fixture'));
        $this->assertDatabaseHas('course_entitlements', ['id' => $id, 'status' => 'revoked']);
        $this->assertDatabaseHas('entitlement_events', ['operation_key' => 'second', 'previous_status' => 'granted']);
        $this->assertDatabaseCount('entitlement_events', 2);
    }
}
