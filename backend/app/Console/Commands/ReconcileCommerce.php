<?php

namespace App\Console\Commands;

use App\Services\Payments\Checkout;
use App\Services\Payments\Razorpay;
use App\Services\Payments\Settlement;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReconcileCommerce extends Command
{
    protected $signature = 'commerce:reconcile {--order= : Reconcile one local order} {--limit=15 : Maximum number per scheduled run}';

    protected $description = 'Confirm Razorpay orders, captures and refunds against the processor';

    public function handle(Razorpay $gateway, Checkout $checkout, Settlement $settlement): int
    {
        if (! $gateway->enabled()) {
            $this->line('Razorpay reconciliation is disabled.');

            return self::SUCCESS;
        }
        $query = DB::table('orders')->where('gateway_mode', config('razorpay.mode'));
        if ($id = $this->option('order')) {
            $query->where('id', $id);
        } else {
            $query->where(function ($q): void {
                $q->where(fn ($pending) => $pending->whereIn('status', ['created', 'pending', 'failed', 'cancelled'])
                    ->whereNotNull('creation_started_at')->where('created_at', '>=', now()->subDays(7))
                    ->where(fn ($last) => $last->whereNull('reconciled_at')->orWhere('reconciled_at', '<', now()->subMinutes(5))))
                    ->orWhere(fn ($paid) => $paid->whereIn('status', ['paid', 'partially_refunded'])->where('created_at', '>=', now()->subDays(180))
                        ->where(fn ($last) => $last->whereNull('reconciled_at')->orWhere('reconciled_at', '<', now()->subHours(12))))
                    ->orWhere(fn ($refund) => $refund->whereIn('id', DB::table('commerce_refund_requests')
                        ->whereIn('status', ['sending', 'processing'])->select('order_id'))
                        ->where(fn ($last) => $last->whereNull('reconciled_at')->orWhere('reconciled_at', '<', now()->subMinutes(5))));
            })->orderByRaw('CASE WHEN reconciled_at IS NULL THEN 0 ELSE 1 END')->orderBy('reconciled_at')->orderBy('id');
        }
        $failures = 0;
        foreach ($query->limit(max(1, min(100, (int) $this->option('limit'))))->get() as $order) {
            try {
                $settlement->reconcile($order, $checkout);
            } catch (Throwable $error) {
                $failures++;
                DB::table('orders')->where('id', $order->id)->update(['reconciled_at' => now()]);
                Log::warning('Razorpay reconciliation needs retry.', ['order_id' => $order->id, 'exception' => $error::class]);
            }
        }

        return $failures ? self::FAILURE : self::SUCCESS;
    }
}
