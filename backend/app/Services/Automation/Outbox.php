<?php

namespace App\Services\Automation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Outbox
{
    public function __construct(private Audience $audience) {}

    public function enabled(): bool
    {
        return (bool) DB::table('automation_controls')->where('id', 1)->value('enabled');
    }

    public function expand(int $limit = 100): void
    {
        DB::table('automation_events')->whereNotNull('public_id')->whereNull('processed_at')->orderBy('id')
            ->limit($limit)->pluck('id')->each(fn ($id) => $this->expandEvent($id));
    }

    private function expandEvent(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $event = DB::table('automation_events')->whereNull('processed_at')->lockForUpdate()->find($id);
            if (! $event || ! $this->enabled()) {
                return;
            }
            $key = array_search($event->event_type, array_map(fn ($definition) => $definition[0], Scenarios::DEFINITIONS), true);
            $scenario = $key !== false ? DB::table('automation_scenarios')->where('key', $key)->first() : null;
            if (! $scenario?->enabled || $event->created_at < now()->subDays(2)->toDateTimeString()) {
                DB::table('automation_events')->where('id', $id)->update(['processed_at' => now()]);

                return;
            }

            $payload = json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR);
            $snapshot = $payload['references']['campaign_template'] ?? [];
            $channels = array_intersect(json_decode($scenario->channels, true, flags: JSON_THROW_ON_ERROR),
                $snapshot['channels'] ?? Scenarios::CHANNELS);
            $recipients = $this->audience->query($snapshot['segment'] ?? $scenario->segment, $payload['recipient'], $payload['references'], $key === 'mentor_escalation')
                ->where('users.id', '>', $event->recipient_cursor)->orderBy('users.id')->limit(100)->pluck('users.id');
            $rows = [];
            foreach ($recipients as $user) {
                foreach ($channels as $channel) {
                    if (! $this->audience->consent($user, $channel, Scenarios::purpose($key))) {
                        continue;
                    }
                    $rows[] = ['automation_event_id' => $id, 'public_id' => (string) Str::uuid(), 'scenario' => $key,
                        'campaign_id' => $payload['references']['campaign_id'] ?? null, 'user_id' => $user, 'channel' => $channel,
                        'status' => 'queued', 'available_at' => now(), 'created_at' => now(), 'updated_at' => now()];
                }
            }
            if ($rows) {
                DB::table('delivery_logs')->upsert($rows, ['automation_event_id', 'scenario', 'user_id', 'channel'], ['scenario']);
            }
            DB::table('automation_events')->where('id', $id)->update($recipients->count() < 100
                ? ['processed_at' => now()] : ['recipient_cursor' => $recipients->last()]);
        }, attempts: 3);
    }
}
