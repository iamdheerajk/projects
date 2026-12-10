<?php

namespace App\Services\Payments;

use App\Models\User;
use App\Services\AdminAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RefundRequests
{
    public function __construct(private Razorpay $gateway, private Settlement $settlement, private AdminAudit $audit) {}

    public function request(object $order, string $key, string $reason): object
    {
        return DB::transaction(function () use ($order, $key, $reason): object {
            $row = DB::table('orders')->where('id', $order->id)->lockForUpdate()->first();
            $query = DB::table('commerce_refund_requests')->where('order_id', $row->id);
            if ($existing = (clone $query)->where('request_key', $key)->first()) {
                abort_unless($existing->reason === $reason, 409);

                return $existing;
            }
            abort_unless(in_array($row->status, ['paid', 'partially_refunded'], true) && $row->gateway_mode, 409);
            abort_if((clone $query)->whereIn('status', ['requested', 'sending', 'processing'])->exists(), 409, 'A refund request is already open.');
            $id = DB::table('commerce_refund_requests')->insertGetId([
                'order_id' => $row->id, 'request_key' => $key, 'receipt_ref' => 'f5r_'.Str::uuid(),
                'reason' => $reason, 'status' => 'requested', 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $query->find($id);
        }, attempts: 3);
    }

    public function decide(int $id, User $actor, string $action, string $reason, ?int $amount): object
    {
        $request = DB::table('commerce_refund_requests')->find($id);
        abort_unless($request, 404);
        $purchased = DB::table('orders')->find($request->order_id);
        if ($action === 'approve' && $request->status === 'requested') {
            abort_unless($this->gateway->enabled() && $purchased->gateway_mode === config('razorpay.mode'), 503);
            $capture = DB::table('payments')->where('order_id', $purchased->id)->where('status', 'captured')->where('provider', 'razorpay')->first();
            abort_unless($capture, 409);
            $this->settlement->payment($purchased, $capture->external_id, true);
        }
        $command = DB::transaction(function () use ($id, $actor, $action, $reason, $amount, $purchased): ?array {
            $order = DB::table('orders')->where('id', $purchased->id)->lockForUpdate()->first();
            $query = DB::table('commerce_refund_requests')->where('id', $id);
            $current = $query->lockForUpdate()->first();
            if ($current->status !== 'requested') {
                abort_unless((int) $current->reviewer_id === $actor->id && $current->decision === $reason &&
                    ($action === 'deny' ? $current->status === 'denied' : $current->amount_minor && (int) $current->amount_minor === $amount), 409);

                return null;
            }
            $context = ['decision' => $reason, 'reviewer_id' => $actor->id, 'updated_at' => now()];
            if ($action === 'deny') {
                $query->update($context + ['status' => 'denied']);
                $this->audit->record($actor, 'commerce.refund.denied', 'refund_request', $id);

                return null;
            }
            abort_unless(in_array($order->status, ['paid', 'partially_refunded'], true), 409);
            $payment = DB::table('payments')->where('order_id', $order->id)->where('status', 'captured')->where('provider', 'razorpay')->first();
            abort_unless($payment && $amount !== null && $amount > 0, 422);
            $refunded = DB::table('refunds')->where('payment_id', $payment->id)->where('status', 'recorded')->pluck('amount')
                ->sum(fn ($value) => Money::minor($value));
            abort_if($amount > Money::minor($payment->amount) - $refunded, 422, 'Refund exceeds the balance.');
            $query->update($context + ['status' => 'sending', 'amount_minor' => $amount]);
            $this->audit->record($actor, 'commerce.refund.approved', 'refund_request', $id, ['amount_minor' => $amount]);

            return [$payment->external_id, $amount, $current->receipt_ref];
        }, attempts: 3);
        if ($command) {
            // Never resend an ambiguous financial POST. Processor reconciliation finds the refund by its receipt.
            $remote = $this->gateway->refund(...$command);
            $reference = (string) ($remote['id'] ?? '');
            abort_unless(Razorpay::validId($reference, 'rfnd') && ($remote['receipt'] ?? null) === $command[2]
                && ($remote['payment_id'] ?? null) === $command[0] && ($remote['amount'] ?? null) === $command[1], 409);
            DB::table('commerce_refund_requests')->where('id', $id)->where('status', 'sending')->update([
                'gateway_refund_id' => $reference, 'status' => 'processing', 'updated_at' => now(),
            ]);
            $this->settlement->payment($purchased, $command[0], true);
        }

        return DB::table('commerce_refund_requests')->find($id);
    }
}
