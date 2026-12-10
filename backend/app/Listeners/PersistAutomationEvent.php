<?php

namespace App\Listeners;

use App\Events\AutomationOccurred;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PersistAutomationEvent
{
    public function handle(AutomationOccurred $event): void
    {
        DB::table('automation_events')->upsert([
            'event_type' => $event->name, 'operation_key' => $event->name.':'.$event->key,
            'public_id' => (string) Str::uuid(),
            'payload' => json_encode(['recipient' => $event->recipient, 'references' => $event->references], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ], ['operation_key'], ['operation_key']);
    }
}
