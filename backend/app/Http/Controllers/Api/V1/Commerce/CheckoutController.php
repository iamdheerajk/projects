<?php

namespace App\Http\Controllers\Api\V1\Commerce;

use App\Services\Payments\Checkout;
use App\Services\Payments\Money;
use App\Services\Payments\Razorpay;
use App\Services\Payments\RefundRequests;
use App\Services\Payments\Settlement;
use App\Services\StudentLearning;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CheckoutController
{
    public function __construct(private Checkout $checkout, private Razorpay $gateway, private Settlement $settlement) {}

    public function quote(Request $request, string $slug): JsonResponse
    {
        $fields = $request->validate(['coupon' => ['nullable', 'string', 'regex:/\A[A-Z0-9_-]{1,40}\z/i']]);

        return $this->result($this->checkout->quote($request->user()->id, $slug, $this->code($fields)));
    }

    public function place(Request $request, string $slug): JsonResponse
    {
        $fields = $request->validate([
            'coupon' => ['nullable', 'string', 'regex:/\A[A-Z0-9_-]{1,40}\z/i'],
            'request_key' => ['required', 'uuid'],
        ]);
        $order = $this->checkout->place($request->user()->id, $slug, $this->code($fields), $fields['request_key']);

        return $this->result($this->payload($order));
    }

    public function history(Request $request): JsonResponse
    {
        $request->validate(['page' => ['nullable', 'integer', 'between:1,10000']]);
        $page = DB::table('orders')->where('user_id', $request->user()->id)->whereNotNull('gateway_mode')
            ->latest('id')->paginate(12)->through(fn ($order) => $this->payload($order, false));

        return $this->result($page);
    }

    public function show(Request $request, int $order): JsonResponse
    {
        return $this->result($this->payload($this->owned($request, $order)));
    }

    public function refresh(Request $request, int $order): JsonResponse
    {
        return $this->result($this->payload($this->settlement->reconcile($this->owned($request, $order), $this->checkout)));
    }

    public function cancel(Request $request, int $order): JsonResponse
    {
        $request->validate(['confirm' => ['required', 'accepted']]);

        return $this->result($this->payload($this->checkout->cancel($this->owned($request, $order))));
    }

    public function verify(Request $request, int $order): JsonResponse
    {
        $fields = $request->validate([
            'razorpay_order_id' => ['required', 'string', 'max:80'],
            'razorpay_payment_id' => ['required', 'string', 'max:80'],
            'razorpay_signature' => ['required', 'string', 'size:64'],
        ]);
        $order = $this->owned($request, $order);
        $reference = $fields['razorpay_payment_id'];
        abort_unless($order->gateway_mode === config('razorpay.mode') && $order->gateway_order_id
            && $order->gateway_order_id === $fields['razorpay_order_id'] && Razorpay::validId($reference, 'pay'), 422);
        abort_unless($this->gateway->verifyCallback($order->gateway_order_id, $reference, $fields['razorpay_signature']), 422, 'Payment signature is invalid.');
        $this->settlement->payment($order, $reference);

        return $this->result($this->payload(DB::table('orders')->find($order->id)));
    }

    public function refund(Request $request, int $order, RefundRequests $refunds): JsonResponse
    {
        $fields = $request->validate(['request_key' => ['required', 'uuid'], 'reason' => ['required', 'string', 'between:5,2000']]);
        $order = $this->owned($request, $order);
        $refunds->request($order, $fields['request_key'], $fields['reason']);

        return $this->result($this->payload($order));
    }

    private function owned(Request $request, int $order): object
    {
        $row = DB::table('orders')->where('user_id', $request->user()->id)->whereNotNull('gateway_mode')->find($order);
        abort_unless($row, 404);

        return $row;
    }

    private function code(array $fields): ?string
    {
        return isset($fields['coupon']) ? strtoupper($fields['coupon']) : null;
    }

    private function payload(object $order, bool $details = true): array
    {
        $item = DB::table('order_items')->join('courses', 'courses.id', '=', 'order_items.course_id')
            ->where('order_id', $order->id)->first(['course_title', 'courses.slug', 'order_items.access_days', 'order_items.course_id']);
        $row = [
            'id' => $order->id, 'status' => $order->status, 'currency' => $order->currency, 'mode' => $order->gateway_mode,
            'total_minor' => Money::minor($order->total), 'subtotal_minor' => Money::minor($order->subtotal),
            'discount_minor' => Money::minor($order->discount), 'coupon' => $order->coupon_code, 'reference' => $order->receipt_ref,
            'course' => $item ? ['course_title' => $item->course_title, 'slug' => $item->slug, 'access_days' => $item->access_days] : null,
            'created_at' => $order->created_at,
        ];
        if (! $details) {
            return $row;
        }
        $payments = DB::table('payments')->where('order_id', $order->id)->latest('id')->get(['external_id', 'status', 'amount', 'created_at']);
        $refunds = DB::table('refunds')->whereIn('payment_id', DB::table('payments')->where('order_id', $order->id)->select('id'))
            ->where('status', 'recorded')->latest('id')->get(['external_id', 'amount', 'created_at']);
        $canPay = $this->gateway->enabled() && $order->gateway_mode === config('razorpay.mode');
        $canCheckout = $canPay && in_array($order->status, ['pending', 'failed', 'cancelled'], true) && $order->gateway_order_id;
        if ($canCheckout) {
            $learning = app(StudentLearning::class);
            $canCheckout = $item && $learning->published()->where('id', $item->course_id)->exists()
                && $learning->lessons($item->course_id)->exists() && ! $learning->access($order->user_id, $item->course_id);
        }

        return $row + [
            'checkout' => $canCheckout ? ['key' => config('razorpay.key_id'), 'order_id' => $order->gateway_order_id] : null,
            'can_refresh' => $canPay && ($order->gateway_order_id || $order->status === 'created'),
            'can_cancel' => in_array($order->status, ['pending', 'failed'], true) || ($order->status === 'created' && ! $order->creation_started_at),
            'payments' => $payments, 'refunds' => $refunds,
            'refund_requests' => DB::table('commerce_refund_requests')->where('order_id', $order->id)->latest('id')
                ->get(['id', 'status', 'amount_minor', 'reason', 'decision', 'created_at']),
        ];
    }

    private function result(mixed $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
