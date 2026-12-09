<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class EntitlementLedger
{
    public function change(int $user, int $course, string $status, string $key, string $reason, ?int $actor = null, ?DateTimeInterface $expiresAt = null): int
    {
        if (! in_array($status, ['granted', 'revoked'], true) || trim($key) === '' || trim($reason) === '') {
            throw new InvalidArgumentException('An entitlement change needs a valid status, operation key and reason.');
        }

        return DB::transaction(function () use ($user, $course, $status, $key, $reason, $actor, $expiresAt): int {
            if (! DB::table('users')->where('id', $user)->lockForUpdate()->first()) {
                throw new DomainException('Unknown entitlement recipient.');
            }
            $query = DB::table('course_entitlements')->where('user_id', $user)->where('course_id', $course);
            $entitlement = $query->first();
            $event = DB::table('entitlement_events')->where('operation_key', $key)->first();
            $expiry = $expiresAt ? CarbonImmutable::instance($expiresAt)->utc()->toDateTimeString() : null;

            if ($event) {
                if ((int) $event->course_entitlement_id !== (int) $entitlement?->id || $event->new_status !== $status
                    || $event->reason !== $reason || $event->actor_id != $actor || $event->expires_at !== $expiry) {
                    throw new DomainException('The operation key is already bound to a different entitlement change.');
                }

                return $event->course_entitlement_id;
            }

            $state = ['status' => $status, 'expires_at' => $expiry, 'updated_at' => now()];
            if ($entitlement) {
                $query->update($state);
                $id = $entitlement->id;
            } else {
                $id = DB::table('course_entitlements')->insertGetId($state + [
                    'user_id' => $user, 'course_id' => $course, 'created_at' => now(),
                ]);
            }

            DB::table('entitlement_events')->insert([
                'course_entitlement_id' => $id, 'actor_id' => $actor, 'previous_status' => $entitlement?->status,
                'new_status' => $status, 'reason' => $reason, 'operation_key' => $key, 'expires_at' => $expiry,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return $id;
        }, attempts: 3);
    }
}
