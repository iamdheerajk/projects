<?php

namespace App\Http\Controllers\Api\V1\Commerce;

use App\Models\User;
use App\Services\AdminAudit;
use App\Services\Payments\AccessSources;
use App\Services\Payments\Checkout;
use App\Services\Payments\Money;
use App\Services\Payments\RefundRequests;
use App\Services\Payments\Settlement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminCommerceController
{
    public function refunds(Request $request): JsonResponse
    {
        $input = $request->validate(['page' => ['nullable', 'integer', 'between:1,10000']]);
        $rows = DB::table('commerce_refund_requests as requests')->join('orders', 'orders.id', '=', 'requests.order_id')
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')->join('users', 'users.id', '=', 'orders.user_id')
            ->select(['requests.id', 'requests.order_id', 'requests.reason', 'requests.decision', 'requests.status', 'requests.amount_minor',
                'orders.currency', 'orders.total', 'orders.gateway_mode as mode', 'users.name as learner', 'order_items.course_title'])
            ->addSelect(['refunded' => DB::table('refunds')->join('payments', 'payments.id', '=', 'refunds.payment_id')
                ->whereColumn('payments.order_id', 'orders.id')->where('refunds.status', 'recorded')->selectRaw('COALESCE(SUM(refunds.amount), 0)')])
            ->orderByRaw("CASE WHEN requests.status = 'requested' THEN 0 ELSE 1 END")->latest('requests.id')->paginate(15, ['*'], 'page', $input['page'] ?? null)
            ->through(function ($row) {
                $row->remaining_minor = Money::minor($row->total) - Money::minor($row->refunded);

                return $row;
            });

        return $this->result($rows);
    }

    public function decide(Request $request, int $refund, RefundRequests $refunds): JsonResponse
    {
        $fields = $request->validate([
            'action' => ['required', 'in:approve,deny'], 'confirm' => ['required', 'accepted'],
            'amount_minor' => ['required_if:action,approve', 'nullable', 'integer', 'between:1,100000000'],
            'decision' => ['required', 'string', 'between:5,2000'],
        ]);
        $row = $refunds->decide($refund, $request->user(), $fields['action'], $fields['decision'], isset($fields['amount_minor']) ? (int) $fields['amount_minor'] : null);

        return $this->result(['status' => $row->status, 'id' => $row->id]);
    }

    public function reconcile(int $order, Settlement $settlement, Checkout $checkout): JsonResponse
    {
        $row = DB::table('orders')->whereNotNull('gateway_mode')->find($order);
        abort_unless($row, 404);

        return $this->result(['id' => $row->id, 'status' => $settlement->reconcile($row, $checkout)->status]);
    }

    public function coupons(): JsonResponse
    {
        return $this->result(DB::table('coupons')->latest('id')->paginate(15));
    }

    public function saveCoupon(Request $request, AdminAudit $audit): JsonResponse
    {
        $request->merge(['code' => is_string($request->input('code')) ? strtoupper($request->input('code')) : $request->input('code')]);
        $fields = $request->validate([
            'code' => ['required', 'string', 'regex:/\A[A-Z0-9_-]{1,40}\z/', 'unique:coupons,code'],
            'discount_type' => ['required', 'in:percent,fixed'], 'amount' => ['required', 'numeric', 'decimal:0,2', 'between:0.01,1000000'],
            'currency' => ['required_if:discount_type,fixed', 'nullable', Rule::in(['INR', 'USD', 'EUR', 'GBP'])],
            'expires_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:now'],
            'max_redemptions' => ['nullable', 'integer', 'between:1,100000'],
        ]);
        if ($fields['discount_type'] === 'percent' && (float) $fields['amount'] >= 100) {
            throw ValidationException::withMessages(['amount' => 'Use a percentage below 100.']);
        }
        $fields['currency'] = $fields['discount_type'] === 'fixed' ? $fields['currency'] : null;
        $fields['expires_at'] = isset($fields['expires_at']) ? str_replace('T', ' ', $fields['expires_at']).':00' : null;
        $id = DB::transaction(function () use ($request, $fields, $audit): int {
            $id = DB::table('coupons')->insertGetId($fields + ['active' => true, 'created_at' => now(), 'updated_at' => now()]);
            $audit->record($request->user(), 'commerce.coupon.created', 'coupon', $id);

            return $id;
        });

        return $this->result(['id' => $id]);
    }

    public function disableCoupon(Request $request, int $coupon, AdminAudit $audit): JsonResponse
    {
        $request->validate(['confirm' => ['required', 'accepted']]);
        DB::transaction(function () use ($request, $coupon, $audit): void {
            $query = DB::table('coupons')->where('id', $coupon);
            abort_unless($query->lockForUpdate()->first(), 404);
            if ($query->where('active', true)->update(['active' => false, 'updated_at' => now()])) {
                $audit->record($request->user(), 'commerce.coupon.disabled', 'coupon', $coupon);
            }
        });

        return $this->result(['disabled' => true]);
    }

    public function access(Request $request, AccessSources $sources): JsonResponse
    {
        $fields = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'], 'course_id' => ['required', 'integer', 'exists:courses,id'],
            'action' => ['required', 'in:grant,revoke'], 'request_key' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'between:5,160'], 'access_days' => ['nullable', 'integer', 'between:1,36500'],
            'confirm' => ['required', 'accepted'],
        ]);
        abort_if($fields['action'] === 'grant' && ! User::query()->findOrFail($fields['user_id'])->can('onboarding.manage-own'), 422);
        $sources->manual($fields['user_id'], $fields['course_id'], $fields['action'], $fields['request_key'],
            $fields['reason'], $request->user()->id, $fields['access_days'] ?? null);

        return $this->result(['recorded' => true]);
    }

    private function result(mixed $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
