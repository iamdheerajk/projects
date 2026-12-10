<?php

namespace App\Services\Payments;

use App\Events\AutomationOccurred;
use App\Services\EntitlementLedger;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class AccessSources
{
    public function __construct(private EntitlementLedger $ledger) {}

    /** Call with the learner row locked. Existing Phase 0–9 access becomes an independent source. */
    private function sources(int $user, int $course): Builder
    {
        $sources = DB::table('course_access_sources')->where('user_id', $user)->where('course_id', $course);
        if (! (clone $sources)->exists()) {
            $legacy = DB::table('course_entitlements')->where('user_id', $user)->where('course_id', $course)->where('status', 'granted')->first();
            if ($legacy) {
                DB::table('course_access_sources')->insert([
                    'user_id' => $user, 'course_id' => $course, 'source' => 'manual', 'reference' => 'base',
                    'expires_at' => $legacy->expires_at, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        return $sources;
    }

    private function project(int $user, int $course, string $key, string $reason, ?int $actor = null): void
    {
        $best = DB::table('course_access_sources')->where('user_id', $user)->where('course_id', $course)
            ->whereNull('revoked_at')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderByRaw('CASE WHEN expires_at IS NULL THEN 0 ELSE 1 END')->orderByDesc('expires_at')->first();
        $this->ledger->change($user, $course, $best ? 'granted' : 'revoked', $key, $reason, $actor, $best?->expires_at ? Carbon::parse($best->expires_at) : null);
    }

    public function paid(object $order, object $item, DateTimeInterface $capturedAt): void
    {
        $sources = $this->sources($order->user_id, $item->course_id);
        if ((clone $sources)->where('source', 'razorpay')->where('reference', (string) $order->id)->exists()) {
            return;
        }
        DB::table('course_access_sources')->insert([
            'user_id' => $order->user_id, 'course_id' => $item->course_id, 'source' => 'razorpay', 'reference' => (string) $order->id,
            'expires_at' => $item->access_days ? Carbon::instance($capturedAt)->addDays($item->access_days) : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->activateEnrollment($order->user_id, $item->course_id);
        $this->project($order->user_id, $item->course_id, 'razorpay-order:'.$order->id, 'Verified Razorpay capture');
        event(new AutomationOccurred('course.purchased', (string) $order->id, $order->user_id, ['course_id' => $item->course_id, 'order_id' => $order->id]));
    }

    public function fullyRefunded(object $order, object $item): void
    {
        $changed = $this->sources($order->user_id, $item->course_id)->where('source', 'razorpay')->where('reference', (string) $order->id)
            ->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
        if ($changed) {
            $this->project($order->user_id, $item->course_id, 'razorpay-full-refund:'.$order->id, 'Verified full refund of course purchase');
        }
    }

    public function manual(int $user, int $course, string $action, string $key, string $reason, int $actor, ?int $days): void
    {
        DB::transaction(function () use ($user, $course, $action, $key, $reason, $actor, $days): void {
            abort_unless(DB::table('users')->where('id', $user)->lockForUpdate()->first(), 404);
            $operation = "manual-access:$user:$course:$key";
            $event = DB::table('entitlement_events')->where('operation_key', $operation)->first();
            $label = 'Admin '.$action.($action === 'grant' ? ($days ? " ($days days)" : ' (lifetime)') : '').': '.$reason;
            if ($event) {
                abort_unless((int) $event->actor_id === $actor && $event->reason === $label, 409);

                return;
            }
            $sources = $this->sources($user, $course);
            if ($action === 'grant') {
                DB::table('course_access_sources')->upsert([
                    'user_id' => $user, 'course_id' => $course, 'source' => 'manual', 'reference' => 'base',
                    'expires_at' => $days ? now()->addDays($days) : null, 'revoked_at' => null,
                    'created_at' => now(), 'updated_at' => now(),
                ], ['source', 'reference', 'user_id', 'course_id'], ['expires_at', 'revoked_at', 'updated_at']);
                $this->activateEnrollment($user, $course);
            } else {
                $sources->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            }
            $this->project($user, $course, $operation, $label, $actor);
        }, attempts: 3);
    }

    private function activateEnrollment(int $user, int $course): void
    {
        $query = DB::table('enrollments')->where('user_id', $user)->where('course_id', $course);
        if (! $query->exists()) {
            DB::table('enrollments')->insert([
                'user_id' => $user, 'course_id' => $course, 'status' => 'active',
                'enrolled_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            event(new AutomationOccurred('course.enrolled', "$user:$course", $user, ['course_id' => $course]));
        } else {
            $query->where('status', 'cancelled')->update(['status' => 'active', 'updated_at' => now()]);
        }
    }
}
