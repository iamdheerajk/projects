<?php

namespace App\Services;

use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CommerceLedger
{
    public function capture(int $orderId, string $provider, string $reference, string $amount, string $currency): int
    {
        $cents = $this->minorUnits($amount);

        return DB::transaction(function () use ($orderId, $provider, $reference, $amount, $currency, $cents): int {
            $order = DB::table('orders')->where('id', $orderId)->lockForUpdate()->first();
            if (! $order || $order->currency !== $currency) {
                throw new DomainException('The capture currency must match the order.');
            }

            $existing = DB::table('payments')->where('provider', $provider)->where('external_id', $reference)->first();
            if ($existing) {
                if ((int) $existing->order_id !== $orderId || $this->minorUnits($existing->amount) !== $cents) {
                    throw new DomainException('The payment reference is already bound to another capture.');
                }

                return $existing->id;
            }

            if ($order->status !== 'pending' || $this->minorUnits($order->total) !== $cents) {
                throw new DomainException('The capture must match a pending order total.');
            }

            $id = DB::table('payments')->insertGetId([
                'order_id' => $orderId, 'provider' => $provider, 'external_id' => $reference,
                'amount' => $amount, 'status' => 'captured', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('orders')->where('id', $orderId)->update(['status' => 'paid', 'updated_at' => now()]);

            return $id;
        }, attempts: 3);
    }

    public function refund(int $paymentId, string $reference, string $amount): int
    {
        $cents = $this->minorUnits($amount);

        return DB::transaction(function () use ($paymentId, $reference, $amount, $cents): int {
            $payment = DB::table('payments')->where('id', $paymentId)->lockForUpdate()->first();
            $refunds = DB::table('refunds')->where('payment_id', $paymentId);
            $existing = (clone $refunds)->where('external_id', $reference)->first();
            if ($existing) {
                if ($this->minorUnits($existing->amount) !== $cents) {
                    throw new DomainException('The refund reference is already bound to another amount.');
                }

                return $existing->id;
            }

            $refunded = $refunds->where('status', 'recorded')->pluck('amount')
                ->sum(fn ($value) => $this->minorUnits($value));
            if (! $payment || $payment->status !== 'captured' || $refunded + $cents > $this->minorUnits($payment->amount)) {
                throw new DomainException('The refund exceeds the available capture.');
            }

            $id = DB::table('refunds')->insertGetId([
                'payment_id' => $paymentId, 'external_id' => $reference, 'amount' => $amount,
                'status' => 'recorded', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $fullyRefunded = $refunded + $cents === $this->minorUnits($payment->amount);
            DB::table('orders')->where('id', $payment->order_id)->update([
                'status' => $fullyRefunded ? 'refunded' : 'partially_refunded', 'updated_at' => now(),
            ]);

            return $id;
        }, attempts: 3);
    }

    private function minorUnits(string $amount): int
    {
        if (! preg_match('/\A\d{1,12}(?:\.\d{1,2})?\z/', $amount)) {
            throw new InvalidArgumentException('Expected a decimal amount with at most two fractional digits.');
        }

        [$whole, $fraction] = array_pad(explode('.', $amount), 2, '');
        $cents = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
        if ($cents <= 0) {
            throw new InvalidArgumentException('Expected a positive amount.');
        }

        return $cents;
    }
}
