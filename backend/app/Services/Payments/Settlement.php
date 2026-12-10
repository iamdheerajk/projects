<?php

namespace App\Services\Payments;

use App\Services\CommerceLedger;
use Illuminate\Support\Facades\DB;

final class Settlement
{
    public function __construct(private Razorpay $gateway, private CommerceLedger $ledger, private AccessSources $access) {}

    public function payment(object $order, string $reference, bool $checkRefunds = false): void
    {
        abort_unless($order->gateway_mode === config('razorpay.mode') && $order->gateway_order_id, 409);
        $this->apply($order, $reference, $this->gateway->payment($reference), $checkRefunds);
    }

    private function apply(object $order, string $reference, array $remote, bool $checkRefunds = false): void
    {
        abort_unless(Razorpay::validId($reference, 'pay'), 409);
        $amount = Money::minor($order->total);
        abort_unless(($remote['id'] ?? null) === $reference && ($remote['order_id'] ?? null) === $order->gateway_order_id
            && ($remote['amount'] ?? null) === $amount && ($remote['currency'] ?? null) === $order->currency, 409, 'Payment details do not match the order.');
        if (($remote['status'] ?? null) === 'failed') {
            $this->failed($order, $reference);

            return;
        }
        if (! in_array($remote['status'] ?? null, ['captured', 'refunded'], true) || ($remote['captured'] ?? null) !== true) {
            return;
        }

        $refunded = $remote['amount_refunded'] ?? 0;
        abort_unless(is_int($refunded) && $refunded >= 0 && $refunded <= $amount, 409);
        if ($remote['status'] === 'refunded') {
            $refunded = $amount;
        }
        $refunds = $checkRefunds || $refunded > 0 ? $this->gateway->refunds($reference) : [];
        $sum = 0;
        $seen = [];
        foreach ($refunds as $refund) {
            $id = $refund['id'] ?? '';
            abort_unless(is_string($id) && Razorpay::validId($id, 'rfnd') && ! isset($seen[$id])
                && ($refund['payment_id'] ?? null) === $reference && ($refund['currency'] ?? $order->currency) === $order->currency
                && is_int($refund['amount'] ?? null) && $refund['amount'] > 0 && $refund['amount'] <= $amount, 409);
            $seen[$id] = true;
            $sum += ($refund['status'] ?? '') === 'processed' ? $refund['amount'] : 0;
        }
        abort_if($sum < $refunded || $sum > $amount, 503, 'Refund totals are awaiting provider confirmation.');

        DB::transaction(function () use ($order, $reference, $refunds): void {
            DB::table('users')->where('id', $order->user_id)->lockForUpdate()->first();
            $row = DB::table('orders')->where('id', $order->id)->lockForUpdate()->first();
            $item = DB::table('order_items')->where('order_id', $row->id)->first();
            abort_unless($item && $row->gateway_order_id === $order->gateway_order_id, 409);
            $previous = DB::table('payments')->where('order_id', $row->id)->where('status', 'captured')->first();
            if ($previous) {
                abort_unless($previous->provider === 'razorpay' && $previous->external_id === $reference, 409, 'An order already has a different capture.');
                $payment = $previous->id;
            } else {
                abort_unless(in_array($row->status, ['pending', 'failed', 'cancelled'], true)
                    && ! DB::table('payments')->where('provider', 'razorpay')->where('external_id', $reference)->exists(), 409);
                DB::table('orders')->where('id', $row->id)->update(['status' => 'pending', 'updated_at' => now()]);
                $payment = $this->ledger->capture($row->id, 'razorpay', $reference, $row->total, $row->currency);
                DB::table('coupon_redemptions')->where('order_id', $row->id)->update(['status' => 'redeemed', 'redeemed_at' => now(), 'updated_at' => now()]);
                $this->access->paid($row, $item, now());
                $this->audit($row->id, 'commerce.payment.captured', ['payment_id' => $payment]);
            }
            foreach ($refunds as $refund) {
                $this->applyRefund($row, $payment, $refund);
            }
            if (DB::table('orders')->where('id', $row->id)->value('status') === 'refunded') {
                $this->access->fullyRefunded($row, $item);
            }
        }, attempts: 3);
    }

    private function failed(object $order, string $reference): void
    {
        DB::transaction(function () use ($order, $reference): void {
            DB::table('users')->where('id', $order->user_id)->lockForUpdate()->first();
            $row = DB::table('orders')->where('id', $order->id)->lockForUpdate()->first();
            $existing = DB::table('payments')->where('provider', 'razorpay')->where('external_id', $reference)->first();
            abort_if($existing && (int) $existing->order_id !== (int) $row->id, 409);
            if (! $existing) {
                DB::table('payments')->insert([
                    'order_id' => $row->id, 'provider' => 'razorpay', 'external_id' => $reference,
                    'amount' => $row->total, 'status' => 'failed', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            if ($row->status === 'pending') {
                DB::table('orders')->where('id', $row->id)->update(['status' => 'failed', 'updated_at' => now()]);
            }
        }, attempts: 3);
    }

    private function applyRefund(object $order, int $payment, array $refund): void
    {
        $status = $refund['status'] ?? null;
        if ($status === 'processed') {
            $exists = DB::table('refunds')->where('payment_id', $payment)->where('external_id', $refund['id'])->exists();
            $id = $this->ledger->refund($payment, $refund['id'], Money::decimal($refund['amount']));
            if (! $exists) {
                $this->audit($order->id, 'commerce.refund.recorded', ['refund_id' => $id, 'amount_minor' => $refund['amount']]);
            }
        }
        $receipt = $refund['receipt'] ?? '';
        if (! is_string($receipt) || ! str_starts_with($receipt, 'f5r_')) {
            return;
        }
        $request = DB::table('commerce_refund_requests')->where('order_id', $order->id)->where('receipt_ref', $receipt);
        $current = $request->first();
        if (! $current || ! in_array($current->status, ['sending', 'processing'], true)) {
            return;
        }
        abort_unless((int) $current->amount_minor === $refund['amount'] &&
            (! $current->gateway_refund_id || $current->gateway_refund_id === $refund['id']), 409);

        $request->update([
            'gateway_refund_id' => $refund['id'],
            'status' => match ($status) {
                'processed' => 'processed', 'failed' => 'failed', default => 'processing',
            },
            'updated_at' => now(),
        ]);
    }

    private function audit(int $order, string $event, array $context): void
    {
        DB::table('audit_logs')->insert([
            'actor_id' => null, 'action' => $event, 'subject_type' => 'order', 'subject_identifier' => (string) $order,
            'context' => json_encode($context, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function reconcile(object $order, Checkout $checkout): object
    {
        abort_unless($this->gateway->enabled() && $order->gateway_mode === config('razorpay.mode'), 503);
        $order = $checkout->provision($order, true);
        if ($order->gateway_order_id) {
            $captured = DB::table('payments')->where('order_id', $order->id)->where('provider', 'razorpay')->where('status', 'captured')->value('external_id');
            if ($captured) {
                $this->payment($order, $captured, true);
            } else {
                foreach ($this->gateway->payments($order->gateway_order_id) as $payment) {
                    if (is_string($payment['id'] ?? null)) {
                        $this->apply($order, $payment['id'], $payment);
                    }
                }
            }
        }
        DB::table('orders')->where('id', $order->id)->update(['reconciled_at' => now()]);

        return DB::table('orders')->find($order->id);
    }
}
