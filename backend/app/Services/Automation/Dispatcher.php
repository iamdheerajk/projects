<?php

namespace App\Services\Automation;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

final class Dispatcher
{
    private const MAX_ATTEMPTS = 5;

    public function __construct(private Audience $audience, private Outbox $outbox, private MakeGateway $make, private DeliveryTemplate $templates) {}

    public function run(int $limit = 25): void
    {
        if (! $this->outbox->enabled()) {
            return;
        }
        $this->outbox->expand();
        DB::table('delivery_logs')->whereNotNull('public_id')->where('status', 'claimed')->where('claimed_at', '<=', now()->subDay())
            ->update(['status' => 'failed', 'failure' => 'provider_outcome_unknown', 'updated_at' => now()]);
        DB::table('delivery_logs')->whereNotNull('public_id')->whereIn('status', ['queued', 'waiting'])
            ->where('available_at', '<=', now())->orderBy('available_at')->orderBy('id')->limit($limit)->pluck('id')
            ->each(fn ($id) => $this->send($id));
    }

    public function claim(string $uuid, int $attempt): ?array
    {
        return DB::transaction(function () use ($uuid, $attempt): ?array {
            $row = DB::table('delivery_logs')->where('public_id', $uuid)->lockForUpdate()->first();
            if (! $row || $row->status !== 'waiting' || (int) $row->attempts !== $attempt || Carbon::parse($row->available_at)->lte(now())) {
                return null;
            }
            $prepared = $this->prepare($row);
            if (! $prepared) {
                return null;
            }
            [$event, $scenario, $user] = $prepared;
            $address = $this->audience->address($user, $row->channel);
            if (! $address) {
                $this->update($row, ['status' => 'skipped', 'failure' => 'missing_contact']);

                return null;
            }
            $this->update($row, ['status' => 'claimed', 'claimed_at' => now(), 'failure' => null]);

            return ['delivery_id' => $uuid, 'attempt' => $attempt, 'channel' => $row->channel, 'address' => $address,
                'subject' => $scenario->subject, 'body' => $this->templates->body($scenario, $event, $user), 'whatsapp_template' => $row->channel === 'whatsapp' ? $scenario->whatsapp_template : null,
                'purpose' => Scenarios::purpose($row->scenario),
                'unsubscribe_url' => $row->channel === 'email' ? URL::temporarySignedRoute('automation.unsubscribe', now()->addDays(90), ['delivery' => $uuid]) : null,
                'preferences_url' => rtrim(config('academy.web_url'), '/').'/communication-preferences/'];
        }, attempts: 3);
    }

    public function receipt(string $uuid, int $attempt, string $status): bool
    {
        return DB::transaction(function () use ($uuid, $attempt, $status): bool {
            $row = DB::table('delivery_logs')->where('public_id', $uuid)->lockForUpdate()->first();
            if (! $row || (int) $row->attempts !== $attempt) {
                return false;
            }
            if (($row->status === 'failed' && $row->failure === 'provider_outcome_unknown' && $status === 'unknown') || $row->status === $status || ($row->status === 'delivered' && $status === 'sent')) {
                return true;
            }
            if (! in_array($row->status, ['claimed', 'sent'], true)
                && ! ($row->status === 'failed' && $row->failure === 'provider_outcome_unknown' && in_array($status, ['sent', 'delivered'], true))) {
                return false;
            }
            if ($row->status === 'sent' && $status === 'failed') {
                $this->update($row, ['status' => 'failed', 'failure' => 'provider_outcome_unknown']);

                return true;
            }
            $statusToStore = $status === 'unknown' ? 'failed' : $status;
            $failure = match ($status) {
                'unknown' => 'provider_outcome_unknown', 'failed' => 'provider_rejected', default => null,
            };
            $this->update($row, ['status' => $statusToStore, 'failure' => $failure,
                'delivered_at' => $status === 'delivered' ? now() : null]);

            return true;
        }, attempts: 3);
    }

    public function retry(int $delivery): bool
    {
        return DB::transaction(function () use ($delivery): bool {
            $row = DB::table('delivery_logs')->whereNotNull('public_id')->lockForUpdate()->find($delivery);
            if (! $row || $row->status !== 'failed' || $row->failure === 'provider_outcome_unknown') {
                return false;
            }
            // Keep the monotonically increasing attempt and opaque provider idempotency key.
            $this->update($row, ['status' => 'queued', 'available_at' => now(), 'claimed_at' => null, 'failure' => 'manual_retry']);

            return true;
        }, attempts: 3);
    }

    private function send(int $id): void
    {
        $message = DB::transaction(function () use ($id): ?array {
            $row = DB::table('delivery_logs')->lockForUpdate()->find($id);
            if (! $row || ! in_array($row->status, ['queued', 'waiting'], true) || Carbon::parse($row->available_at)->isFuture()) {
                return null;
            }
            $prepared = $this->prepare($row);
            if (! $prepared) {
                return null;
            }
            [$event, $scenario, $user] = $prepared;
            if ($row->channel === 'in_app') {
                $notification = DB::table('notifications')->insertGetId([
                    'user_id' => $user->id, 'type' => $row->scenario === 'inactivity' ? 'learning_recovery' : 'automation',
                    'title' => $scenario->subject, 'body' => $this->templates->body($scenario, $event, $user), 'operation_key' => 'automation:'.$row->public_id,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->update($row, ['status' => 'delivered', 'notification_id' => $notification, 'delivered_at' => now(), 'failure' => null]);

                return null;
            }
            if (! $this->make->configured() || ($row->channel === 'whatsapp' && ! $scenario->whatsapp_template)) {
                $this->update($row, ['status' => 'failed', 'failure' => 'configuration_required']);

                return null;
            }
            if ($row->attempts >= self::MAX_ATTEMPTS && $row->failure !== 'manual_retry') {
                $this->update($row, ['status' => 'failed', 'failure' => 'retry_limit']);

                return null;
            }
            $attempt = $row->attempts + 1;
            $this->update($row, ['status' => 'waiting', 'attempts' => $attempt, 'available_at' => now()->addMinutes(10), 'failure' => null]);
            DB::table('webhook_deliveries')->insert(['automation_event_id' => $event->id, 'destination_key' => $row->public_id,
                'attempt' => $attempt, 'status' => 'dispatching', 'created_at' => now(), 'updated_at' => now()]);

            return ['version' => 1, 'event_id' => $event->public_id, 'event' => $event->event_type,
                'delivery_id' => $row->public_id, 'scenario' => $row->scenario, 'channel' => $row->channel, 'attempt' => $attempt];
        }, attempts: 3);
        if (! $message) {
            return;
        }
        try {
            $code = $this->make->deliver($message);
        } catch (ConnectionException) {
            $code = 0;
        }

        $accepted = $code >= 200 && $code < 300;
        DB::transaction(function () use ($id, $message, $accepted, $code): void {
            $row = DB::table('delivery_logs')->lockForUpdate()->find($id);
            $transient = $code === 0 || $code === 408 || $code === 429 || $code >= 500;
            $retryAt = now()->addMinutes(min(60, 2 ** min(5, $message['attempt'])));
            $retry = ! $accepted && $transient && $message['attempt'] < self::MAX_ATTEMPTS;
            DB::table('webhook_deliveries')->where('destination_key', $message['delivery_id'])->where('attempt', $message['attempt'])
                ->update(['status' => $accepted ? 'accepted' : 'failed', 'next_attempt_at' => $retry ? $retryAt : null, 'updated_at' => now()]);
            if (! $accepted && $row->status === 'waiting' && (int) $row->attempts === $message['attempt']) {
                $this->update($row, ['status' => $retry ? 'queued' : 'failed', 'available_at' => $retryAt,
                    'failure' => $retry ? 'webhook_unavailable' : 'webhook_failed']);
            }
        }, attempts: 3);
    }

    private function prepare(object $row): ?array
    {
        $scenario = DB::table('automation_scenarios')->where('key', $row->scenario)->first();
        $event = DB::table('automation_events')->find($row->automation_event_id);
        $user = User::query()->lockForUpdate()->find($row->user_id);
        if (! $this->outbox->enabled()) {
            return null;
        }
        $refs = json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR)['references'];
        if ($scenario && isset($refs['campaign_template'])) {
            foreach (['segment', 'subject', 'body', 'whatsapp_template'] as $field) {
                $scenario->$field = $refs['campaign_template'][$field];
            }
        }
        if (! $scenario?->enabled || ! $user || ! in_array($row->channel, json_decode($scenario->channels, true), true)
            || ! $this->audience->consent($row->user_id, $row->channel, Scenarios::purpose($row->scenario))
            || ! $this->audience->matches($user, $scenario, $refs)) {
            $this->update($row, ['status' => 'skipped', 'failure' => 'no_longer_eligible']);

            return null;
        }
        if ($event->created_at < now()->subDays(2)->toDateTimeString()) {
            $this->update($row, ['status' => 'skipped', 'failure' => 'event_expired']);

            return null;
        }
        if ($row->scenario === 'inactivity' && $this->recentRecovery($row)) {
            $this->update($row, ['status' => 'skipped', 'failure' => 'cooldown']);

            return null;
        }
        if ($quiet = $this->audience->quietUntil($user)) {
            $this->update($row, ['status' => 'queued', 'available_at' => $quiet, 'failure' => 'quiet_hours']);

            return null;
        }

        return [$event, $scenario, $user];
    }

    private function recentRecovery(object $row): bool
    {
        $since = now()->subDays(config('engagement.reminder_cooldown_days'));

        return DB::table('delivery_logs')->where('user_id', $row->user_id)->where('channel', $row->channel)
            ->where('scenario', 'inactivity')->where('id', '<>', $row->id)->whereIn('status', ['claimed', 'sent', 'delivered'])
            ->where('updated_at', '>', $since)->exists()
            || ($row->channel === 'in_app' && DB::table('notifications')->where('user_id', $row->user_id)
                ->where('type', 'learning_recovery')->where('created_at', '>', $since)->exists());
    }

    private function update(object $row, array $values): void
    {
        DB::table('delivery_logs')->where('id', $row->id)->update($values + ['updated_at' => now()]);
    }
}
