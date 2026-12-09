<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AdminAudit
{
    public function record(User $actor, string $event, string $type, int|string $id, array $context = []): void
    {
        DB::table('audit_logs')->insert([
            'actor_id' => $actor->id, 'action' => $event, 'subject_type' => $type,
            'subject_identifier' => (string) $id, 'context' => json_encode((object) $context, JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
