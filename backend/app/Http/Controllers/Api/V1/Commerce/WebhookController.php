<?php

namespace App\Http\Controllers\Api\V1\Commerce;

use App\Services\Payments\Checkout;
use App\Services\Payments\Razorpay;
use App\Services\Payments\Settlement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WebhookController
{
    private const EVENTS = ['payment.captured', 'payment.failed', 'order.paid', 'refund.created', 'refund.processed', 'refund.failed'];

    public function __invoke(Request $request, Razorpay $gateway, Checkout $checkout, Settlement $settlement): JsonResponse
    {
        abort_unless($gateway->enabled(), 503);
        $raw = $request->getContent();
        abort_if(strlen($raw) > 500000, 413);
        abort_unless($gateway->verifyWebhook($raw, (string) $request->header('X-Razorpay-Signature')), 401);
        $event = json_decode($raw, true);
        $kind = $event['event'] ?? null;
        $external = (string) $request->header('X-Razorpay-Event-Id');
        abort_unless(is_string($kind) && strlen($kind) <= 100 && preg_match('/\A[a-zA-Z0-9_-]{1,100}\z/', $external), 422);
        $hash = hash('sha256', $raw);
        $provider = 'razorpay:'.config('razorpay.mode');
        DB::table('payment_webhook_events')->insertOrIgnore([
            'provider' => $provider, 'external_id' => $external, 'event_type' => $kind, 'body_hash' => $hash,
            'status' => 'received', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $query = DB::table('payment_webhook_events')->where('provider', $provider)->where('external_id', $external);
        $receipt = $query->first();
        abort_unless($receipt && hash_equals($receipt->body_hash, $hash), 409);
        if (! $receipt->processed_at) {
            $status = in_array($kind, self::EVENTS, true) && $this->apply($event, $kind, $gateway, $checkout, $settlement)
                ? 'processed' : 'ignored';
            $query->whereNull('processed_at')->update(['status' => $status, 'processed_at' => now(), 'updated_at' => now()]);
        }

        return response()->json(['data' => ['accepted' => true]])->header('Cache-Control', 'no-store');
    }

    private function apply(array $event, string $kind, Razorpay $gateway, Checkout $checkout, Settlement $settlement): bool
    {
        $refund = str_starts_with($kind, 'refund.');
        $payload = $event['payload'] ?? [];
        $payment = $payload['payment']['entity'] ?? [];
        $reference = $refund ? ($payload['refund']['entity']['payment_id'] ?? null) : ($payment['id'] ?? null);
        abort_unless(is_string($reference) && Razorpay::validId($reference, 'pay'), 422);
        $orderId = $payment['order_id'] ?? null;
        if ($refund && ! $orderId) {
            $orderId = $gateway->payment($reference)['order_id'] ?? null;
        }
        if (! is_string($orderId) || ! Razorpay::validId($orderId, 'order')) {
            return false;
        }
        $scope = DB::table('orders')->where('gateway_mode', config('razorpay.mode'));
        $order = (clone $scope)->where('gateway_order_id', $orderId)->first();
        if (! $order) {
            $remote = $gateway->fetchOrder($orderId);
            $receipt = $remote['receipt'] ?? '';
            if (! is_string($receipt) || ! str_starts_with($receipt, 'f5o_')) {
                return false;
            }
            $order = $scope->where('receipt_ref', $receipt)->first();
            abort_unless($order && ($remote['id'] ?? null) === $orderId, 503);
            $checkout->attach($order, $remote);
            $order = DB::table('orders')->find($order->id);
        }
        $settlement->payment($order, $reference, $refund);

        return true;
    }
}
