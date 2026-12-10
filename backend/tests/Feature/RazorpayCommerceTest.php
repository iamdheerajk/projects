<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class RazorpayCommerceTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'fixture-api-secret-for-tests';

    private const HOOK = 'fixture-webhook-secret-for-tests';

    protected function setUp(): void
    {
        parent::setUp();
        config()->set([
            'razorpay.enabled' => true, 'razorpay.mode' => 'test', 'razorpay.key_id' => 'rzp_test_fixture',
            'razorpay.key_secret' => self::KEY, 'razorpay.webhook_secret' => self::HOOK, 'razorpay.currencies' => ['INR'],
        ]);
        Http::preventStrayRequests();
    }

    public function test_callback_and_webhook_enforce_order_amount_currency_status_and_entitlement(): void
    {
        [$course, $lesson] = $this->course(30);
        $student = $this->role('student');
        $state = 'authorized';
        $amount = 125000;
        $currency = 'INR';
        $boundOrder = 'order_Learning1';
        Http::fake(function (Request $request) use (&$state, &$amount, &$currency, &$boundOrder) {
            return match (parse_url($request->url(), PHP_URL_PATH)) {
                '/v1/orders' => Http::response(['id' => 'order_Learning1'] + $request->data()),
                '/v1/payments/pay_Attempt1' => Http::response($this->payment('pay_Attempt1', 'order_Learning1', 125000, 'failed')),
                '/v1/payments/pay_Capture1' => Http::response($this->payment('pay_Capture1', $boundOrder, $amount, $state, $currency)),
                default => Http::response([], 404),
            };
        });
        $created = $this->place();
        $path = '/api/v1/student/orders/'.$created['id'];
        $callback = $this->signedCallback('order_Learning1', 'pay_Capture1');
        $this->getJson('/api/v1/student/lessons/'.$lesson)->assertForbidden();
        $this->postJson($path.'/verify', array_replace($callback, ['razorpay_signature' => str_repeat('0', 64)]))->assertUnprocessable();
        Http::assertSentCount(1);
        $amount = 124999;
        $this->postJson($path.'/verify', $callback)->assertConflict();
        $amount = 125000;
        $currency = 'USD';
        $this->postJson($path.'/verify', $callback)->assertConflict();
        $currency = 'INR';
        $boundOrder = 'order_Elsewhere';
        $this->postJson($path.'/verify', $callback)->assertConflict();
        $boundOrder = 'order_Learning1';
        $this->postJson($path.'/verify', $callback)->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertDatabaseCount('course_entitlements', 0);
        $event = $this->event('payment.failed', 'order_Learning1', 'pay_Attempt1');
        $this->webhook('evt_failed1', $event, false)->assertUnauthorized();
        $this->webhook('evt_failed1', $event)->assertOk();
        $this->webhook('evt_failed1', $event)->assertOk();
        $this->assertDatabaseCount('payment_webhook_events', 1);
        $this->getJson($path)->assertJsonPath('data.status', 'failed');
        $this->postJson($path.'/cancel', ['confirm' => true])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $state = 'captured';
        $this->postJson($path.'/verify', $callback)->assertOk()->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.checkout', null)->assertJsonPath('data.payments.0.status', 'captured');
        $this->postJson($path.'/verify', $callback)->assertOk();
        $this->webhook('evt_capture1', $this->event('payment.captured', 'order_Learning1', 'pay_Capture1'))->assertOk();
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseCount('course_access_sources', 1);
        $this->assertDatabaseHas('course_entitlements', ['user_id' => $student->id, 'course_id' => $course,
            'status' => 'granted', 'expires_at' => now()->addDays(30)->toDateTimeString()]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'commerce.payment.captured']);
        $this->getJson('/api/v1/student/lessons/'.$lesson)->assertOk();
        $other = $this->role('student');
        $this->getJson($path)->assertNotFound();
        $this->postJson($path.'/verify', $callback)->assertNotFound();
        $this->getJson('/api/v1/student/orders')->assertJsonPath('data.total', 0);
        $this->assertNotSame($student->id, $other->id);
        $this->travel(31)->days();
        $this->actingAs($student, 'web')->getJson('/api/v1/student/lessons/'.$lesson)->assertForbidden();
    }

    public function test_ambiguous_order_creation_recovers_by_receipt_and_preserves_coupon_snapshot(): void
    {
        $this->course(null);
        $this->role('student');
        DB::table('coupons')->insert([
            'code' => 'SAVE10', 'discount_type' => 'percent', 'amount' => '10.00', 'max_redemptions' => 1,
        ]);
        $posts = 0;
        $remote = null;
        Http::fake(function (Request $request) use (&$posts, &$remote) {
            if ($request->method() === 'POST') {
                $posts++;
                $remote = ['id' => 'order_Interrupted1'] + $request->data();

                return Http::response([], 500);
            }

            return Http::response(['items' => [$remote]]);
        });
        $base = '/api/v1/student/checkout/course-checkout';
        $this->postJson($base.'/quote', ['coupon' => 'save10'])->assertOk()->assertJsonPath('data.total_minor', 112500);
        $key = Str::uuid()->toString();
        $first = $this->postJson($base.'/order', ['request_key' => $key, 'coupon' => 'SAVE10'])->assertOk()->assertJsonPath('data.status', 'created')->json('data');
        $this->postJson($base.'/order', ['request_key' => $key, 'coupon' => 'SAVE10'])->assertOk()->assertJsonPath('data.id', $first['id'])
            ->assertJsonPath('data.checkout.order_id', 'order_Interrupted1')->assertJsonPath('data.total_minor', 112500);
        $this->postJson($base.'/order', ['request_key' => $key])->assertConflict();
        $this->postJson($base.'/order', ['request_key' => Str::uuid()->toString()])->assertOk()->assertJsonPath('data.id', $first['id']);
        $this->assertSame(1, $posts);
        $this->assertSame('order_Interrupted1', DB::table('orders')->value('gateway_order_id'));
        $this->assertDatabaseHas('coupon_redemptions', ['status' => 'reserved', 'order_id' => $first['id']]);
        $this->role('student');
        $this->postJson($base.'/quote', ['coupon' => 'SAVE10'])->assertUnprocessable();
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('course_entitlements', 0);
    }

    public function test_reviewed_refunds_reconcile_once_and_keep_an_independent_admin_grant(): void
    {
        [$course, $lesson] = $this->course(null);
        $student = $this->role('student');
        $refunds = [];
        $posted = 0;
        Http::fake(function (Request $request) use (&$refunds, &$posted) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($path === '/v1/orders') {
                return Http::response(['id' => 'order_Refund1'] + $request->data());
            }
            if ($path === '/v1/payments/pay_Refund1/refund' && $request->method() === 'POST') {
                $posted++;
                $data = ['id' => 'rfnd_Item'.$posted, 'payment_id' => 'pay_Refund1', 'status' => 'processed'] + $request->data();
                $refunds[] = $data;

                return Http::response($data);
            }

            return match ($path) {
                '/v1/payments/pay_Refund1/refunds' => Http::response(['items' => $refunds]),
                '/v1/payments/pay_Refund1' => Http::response($this->payment('pay_Refund1', 'order_Refund1', 125000,
                    array_sum(array_column($refunds, 'amount')) === 125000 ? 'refunded' : 'captured') + ['amount_refunded' => array_sum(array_column($refunds, 'amount'))]),
                default => Http::response([], 404),
            };
        });
        $order = $this->place();
        $path = '/api/v1/student/orders/'.$order['id'];
        $callback = $this->signedCallback('order_Refund1', 'pay_Refund1');
        $this->postJson($path.'/verify', $callback)->assertJsonPath('data.status', 'paid');
        $form = ['request_key' => Str::uuid()->toString(), 'reason' => 'Please review this test purchase.'];
        $requestId = $this->postJson($path.'/refunds', $form)->assertOk()->json('data.refund_requests.0.id');
        $this->postJson($path.'/refunds', $form)->assertOk()->assertJsonCount(1, 'data.refund_requests');
        $adminPath = '/api/v1/admin/commerce/refunds/'.$requestId;
        $part = ['action' => 'approve', 'confirm' => true, 'decision' => 'Partial refund approved.', 'amount_minor' => 25000];
        $this->postJson($adminPath, $part)->assertForbidden();
        $admin = $this->role('admin');
        $this->postJson($adminPath, $part)->assertOk()->assertJsonPath('data.status', 'processed');
        $this->postJson($adminPath, $part)->assertOk()->assertJsonPath('data.status', 'processed');
        $this->assertSame(1, $posted);
        $this->getJson('/api/v1/admin/commerce/refunds')->assertOk()->assertJsonPath('data.data.0.remaining_minor', 100000);
        $this->actingAs($student, 'web')->getJson($path)->assertJsonPath('data.status', 'partially_refunded');
        $this->getJson('/api/v1/student/lessons/'.$lesson)->assertOk();
        $requestId = $this->postJson($path.'/refunds', array_replace($form, ['request_key' => Str::uuid()->toString()]))
            ->assertOk()->json('data.refund_requests.0.id');
        $this->actingAs($admin, 'web');
        $grant = ['user_id' => $student->id, 'course_id' => $course, 'request_key' => Str::uuid()->toString(),
            'action' => 'grant', 'confirm' => true, 'reason' => 'Independent manual access.'];
        $this->postJson('/api/v1/admin/commerce/access', $grant)->assertOk();
        $this->postJson('/api/v1/admin/commerce/refunds/'.$requestId, array_replace($part, ['amount_minor' => 100000]))
            ->assertOk()->assertJsonPath('data.status', 'processed');
        $this->assertSame(2, $posted);
        $this->assertDatabaseCount('refunds', 2);
        $this->assertDatabaseHas('orders', ['id' => $order['id'], 'status' => 'refunded']);
        $this->assertDatabaseHas('course_access_sources', ['source' => 'manual', 'revoked_at' => null]);
        $this->assertNotNull(DB::table('course_access_sources')->where('source', 'razorpay')->value('revoked_at'));
        $this->actingAs($student, 'web')->getJson('/api/v1/student/lessons/'.$lesson)->assertOk();
        $this->actingAs($admin, 'web')->postJson('/api/v1/admin/commerce/access', array_replace($grant, [
            'action' => 'revoke', 'request_key' => Str::uuid()->toString(), 'reason' => 'Remove current grant.',
        ]))->assertOk();
        $this->actingAs($student, 'web')->postJson($path.'/verify', $callback)->assertOk()->assertJsonPath('data.status', 'refunded');
        $this->getJson('/api/v1/student/lessons/'.$lesson)->assertForbidden();
    }

    public function test_refund_event_before_capture_projects_no_active_access_and_reconciles_duplicates(): void
    {
        [, $lesson] = $this->course(null);
        $this->role('student');
        Http::fake(fn (Request $request) => match (parse_url($request->url(), PHP_URL_PATH)) {
            '/v1/orders' => Http::response(['id' => 'order_Refund2'] + $request->data()),
            '/v1/payments/pay_Refund2' => Http::response($this->payment('pay_Refund2', 'order_Refund2', 125000, 'refunded') + ['amount_refunded' => 125000]),
            '/v1/payments/pay_Refund2/refunds' => Http::response(['items' => [['id' => 'rfnd_Full2', 'payment_id' => 'pay_Refund2', 'amount' => 125000, 'status' => 'processed']]]),
            default => Http::response([], 404),
        });
        $order = $this->place();
        $body = ['event' => 'refund.processed', 'payload' => ['refund' => ['entity' => ['payment_id' => 'pay_Refund2']]]];
        $this->webhook('evt_refund2', $body)->assertOk();
        $this->webhook('evt_refund2', $body)->assertOk();
        $this->artisan('commerce:reconcile', ['--order' => $order['id']])->assertSuccessful();
        $this->getJson('/api/v1/student/orders/'.$order['id'])->assertJsonPath('data.status', 'refunded');
        $this->getJson('/api/v1/student/lessons/'.$lesson)->assertForbidden();
        $this->assertDatabaseCount('refunds', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_reconciler_discovers_capture_when_checkout_callback_never_arrives(): void
    {
        [, $lesson] = $this->course(null);
        $this->role('student');
        Http::fake(fn (Request $request) => match (parse_url($request->url(), PHP_URL_PATH)) {
            '/v1/orders' => Http::response(['id' => 'order_Missed1'] + $request->data()),
            '/v1/orders/order_Missed1/payments' => Http::response(['items' => [
                $this->payment('pay_Missed1', 'order_Missed1', 125000, 'captured'),
            ]]),
            '/v1/payments/pay_Missed1' => Http::response($this->payment('pay_Missed1', 'order_Missed1', 125000, 'captured')),
            '/v1/payments/pay_Missed1/refunds' => Http::response(['items' => []]),
            default => Http::response([], 404),
        });
        $order = $this->place();
        $this->getJson('/api/v1/student/lessons/'.$lesson)->assertForbidden();
        $this->artisan('commerce:reconcile', ['--order' => $order['id']])->assertSuccessful();
        $this->artisan('commerce:reconcile', ['--order' => $order['id']])->assertSuccessful();
        $this->getJson('/api/v1/student/lessons/'.$lesson)->assertOk();
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('entitlement_events', 1);
    }

    private function course(?int $days): array
    {
        $id = DB::table('courses')->insertGetId([
            'title' => 'Course checkout fixture', 'slug' => 'course-checkout', 'summary' => 'Synthetic course.',
            'status' => 'published', 'published_at' => now()->subDay(), 'currency' => 'INR', 'price' => '1250.00', 'access_days' => $days,
        ]);
        $module = DB::table('modules')->insertGetId(['course_id' => $id, 'title' => 'Module', 'position' => 1]);
        $lesson = DB::table('lessons')->insertGetId(['module_id' => $module, 'title' => 'Lesson', 'position' => 1]);

        return [$id, $lesson];
    }

    private function role(string $role): User
    {
        $user = User::factory()->create();
        app(AccessControl::class)->grant($user, $role);
        $this->actingAs($user, 'web');

        return $user;
    }

    private function place(): array
    {
        return $this->postJson('/api/v1/student/checkout/course-checkout/order', ['request_key' => Str::uuid()->toString()])
            ->assertOk()->assertJsonPath('data.status', 'pending')->json('data');
    }

    private function signedCallback(string $order, string $payment): array
    {
        return ['razorpay_order_id' => $order, 'razorpay_payment_id' => $payment,
            'razorpay_signature' => hash_hmac('sha256', $order.'|'.$payment, self::KEY)];
    }

    private function payment(string $payment, string $order, int $amount, string $state, string $currency = 'INR'): array
    {
        return ['id' => $payment, 'order_id' => $order, 'amount' => $amount, 'currency' => $currency, 'status' => $state,
            'captured' => in_array($state, ['captured', 'refunded'], true)];
    }

    private function event(string $event, string $order, string $payment): array
    {
        return ['event' => $event, 'payload' => ['payment' => ['entity' => ['id' => $payment, 'order_id' => $order]]]];
    }

    private function webhook(string $key, array $event, bool $valid = true)
    {
        return $this->postJson('/api/v1/webhooks/razorpay', $event, [
            'X-Razorpay-Event-Id' => $key,
            'X-Razorpay-Signature' => hash_hmac('sha256', json_encode($event, JSON_THROW_ON_ERROR), $valid ? self::HOOK : 'invalid'),
        ]);
    }
}
