<?php

namespace App\Services\Payments;

use App\Services\StudentLearning;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class Checkout
{
    public function __construct(private Razorpay $gateway, private StudentLearning $learning) {}

    public function quote(int $user, string $slug, ?string $code): array
    {
        $course = $this->course($slug);
        $active = $this->active($user, $course->id);
        if ($active) {
            return ['order_id' => $active->id, 'subtotal_minor' => Money::minor($active->subtotal),
                'discount_minor' => Money::minor($active->discount), 'total_minor' => Money::minor($active->total),
                'currency' => $active->currency, 'coupon' => $active->coupon_code, 'access_days' => DB::table('order_items')->where('order_id', $active->id)->value('access_days')];
        }
        abort_if($this->learning->access($user, $course->id), 409, 'You already have access.');

        return $this->price($user, $course, $code);
    }

    public function place(int $user, string $slug, ?string $code, string $key): object
    {
        $order = DB::transaction(function () use ($user, $slug, $code, $key): object {
            DB::table('users')->where('id', $user)->lockForUpdate()->first();
            $fingerprint = hash('sha256', $slug."\n".$code."\n".config('razorpay.mode'));
            $replay = DB::table('checkout_requests')->where('user_id', $user)->where('request_key', $key)->first();
            if ($replay) {
                abort_unless(hash_equals($replay->fingerprint, $fingerprint), 409);

                return DB::table('orders')->find($replay->order_id);
            }
            $course = $this->course($slug);
            abort_if($this->learning->access($user, $course->id), 409, 'You already have access.');
            $existing = $this->active($user, $course->id);
            if ($existing) {
                $id = $existing->id;
            } else {
                $price = $this->price($user, $course, $code, true);
                $id = DB::table('orders')->insertGetId([
                    'user_id' => $user, 'status' => 'created', 'gateway_mode' => config('razorpay.mode'),
                    'currency' => $price['currency'], 'total' => Money::decimal($price['total_minor']), 'subtotal' => Money::decimal($price['subtotal_minor']),
                    'discount' => Money::decimal($price['discount_minor']), 'coupon_code' => $price['coupon'], 'receipt_ref' => 'f5o_'.Str::uuid(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('order_items')->insert([
                    'order_id' => $id, 'course_id' => $course->id, 'course_title' => $course->title, 'access_days' => $course->access_days,
                    'unit_price' => Money::decimal($price['subtotal_minor']), 'quantity' => 1, 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($price['coupon_id']) {
                    DB::table('coupon_redemptions')->insert([
                        'coupon_id' => $price['coupon_id'], 'order_id' => $id, 'status' => 'reserved',
                        'redeemed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
            DB::table('checkout_requests')->insert(['request_key' => $key, 'user_id' => $user, 'order_id' => $id, 'fingerprint' => $fingerprint]);

            return DB::table('orders')->find($id);
        }, attempts: 3);

        try {
            return $this->provision($order);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 503) {
                throw $exception;
            }

            return DB::table('orders')->find($order->id);
        }
    }

    public function provision(object $order, bool $recoveryOnly = false): object
    {
        abort_unless($this->gateway->enabled() && $order->gateway_mode === config('razorpay.mode'), 503);
        if ($order->gateway_order_id || $order->status !== 'created') {
            return $order;
        }
        if (! $recoveryOnly && ! $order->creation_started_at &&
            DB::table('orders')->where('id', $order->id)->where('status', 'created')->whereNull('creation_started_at')
                ->update(['creation_started_at' => now(), 'updated_at' => now()])) {
            $remote = $this->gateway->order(Money::minor($order->total), $order->currency, $order->receipt_ref);
        } else {
            $remote = $this->gateway->findOrder($order->receipt_ref);
        }
        if ($remote) {
            $this->attach($order, $remote);
        }

        return DB::table('orders')->find($order->id);
    }

    public function attach(object $order, array $remote): void
    {
        abort_unless(($remote['receipt'] ?? null) === $order->receipt_ref && ($remote['currency'] ?? null) === $order->currency
            && ($remote['amount'] ?? null) === Money::minor($order->total) && Razorpay::validId((string) ($remote['id'] ?? ''), 'order'), 409);

        DB::transaction(function () use ($order, $remote): void {
            $row = DB::table('orders')->where('id', $order->id)->lockForUpdate()->first();
            if ($row->gateway_order_id) {
                abort_unless($row->gateway_order_id === $remote['id'], 409);

                return;
            }
            abort_unless($row->status === 'created', 409);
            DB::table('orders')->where('id', $row->id)->update([
                'status' => 'pending', 'gateway_order_id' => $remote['id'], 'updated_at' => now(),
            ]);
        }, attempts: 3);
    }

    public function cancel(object $order): object
    {
        return DB::transaction(function () use ($order): object {
            DB::table('users')->where('id', $order->user_id)->lockForUpdate()->first();
            $row = DB::table('orders')->where('id', $order->id)->lockForUpdate()->first();
            abort_unless($row->gateway_mode && in_array($row->status, ['created', 'pending', 'failed', 'cancelled'], true), 409);
            // Issued Razorpay orders can still capture. Keep their amount and reservation available for reconciliation.
            abort_if($row->status === 'created' && $row->creation_started_at, 409);
            DB::table('orders')->where('id', $row->id)->update(['status' => 'cancelled', 'updated_at' => now()]);
            if (! $row->gateway_order_id) {
                DB::table('coupon_redemptions')->where('order_id', $row->id)->update(['status' => 'released', 'updated_at' => now()]);
            }

            return DB::table('orders')->find($row->id);
        }, attempts: 3);
    }

    private function course(string $slug): object
    {
        $course = $this->learning->published()->where('slug', $slug)->first();
        abort_unless($course && $this->learning->lessons($course->id)->exists() && Money::minor($course->price) > 0, 404);
        abort_unless($this->gateway->allows($course->currency), 503, 'Checkout is unavailable for this course.');

        return $course;
    }

    private function active(int $user, int $course): ?object
    {
        return DB::table('orders')->where('user_id', $user)->where('gateway_mode', config('razorpay.mode'))
            ->whereIn('id', DB::table('order_items')->where('course_id', $course)->select('order_id'))
            ->where(fn ($q) => $q->whereIn('status', ['created', 'pending', 'failed'])
                ->orWhere(fn (Builder $cancelled) => $cancelled->where('status', 'cancelled')->whereNotNull('gateway_order_id')))
            ->latest('id')->first();
    }

    private function price(int $user, object $course, ?string $code, bool $lock = false): array
    {
        $subtotal = Money::minor($course->price);
        $discount = 0;
        $coupon = null;
        if ($code) {
            $lookup = DB::table('coupons')->where('code', $code)->where('active', true)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
            $coupon = ($lock ? $lookup->lockForUpdate() : $lookup)->first();
            if ($coupon && ($coupon->discount_type === 'percent' || ($coupon->discount_type === 'fixed' && $coupon->currency === $course->currency))) {
                $uses = DB::table('coupon_redemptions')->join('orders', 'orders.id', '=', 'coupon_redemptions.order_id')
                    ->where('coupon_id', $coupon->id)->whereIn('coupon_redemptions.status', ['reserved', 'redeemed']);
                $redemptions = ($lock ? $uses->lockForUpdate() : $uses)->pluck('orders.user_id');
                if (($coupon->max_redemptions === null || $redemptions->count() < $coupon->max_redemptions) && ! $redemptions->contains($user)) {
                    $size = Money::minor($coupon->amount);
                    $discount = $coupon->discount_type === 'percent' ? intdiv($subtotal * $size, 10000) : $size;
                }
            }
            if ($discount < 1 || $subtotal - $discount < 100) {
                throw ValidationException::withMessages(['coupon' => 'This coupon is unavailable for this checkout.']);
            }
        }
        $total = $subtotal - $discount;
        if ($total < 100 || $total > 100000000) {
            throw ValidationException::withMessages(['course' => 'The amount is outside the supported checkout range.']);
        }

        return ['subtotal_minor' => $subtotal, 'discount_minor' => $discount, 'total_minor' => $total,
            'currency' => $course->currency, 'coupon' => $coupon?->code, 'coupon_id' => $coupon?->id, 'access_days' => $course->access_days];
    }
}
