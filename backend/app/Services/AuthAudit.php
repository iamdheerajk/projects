<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AuthAudit
{
    public function record(User $user, string $event, array $context = [], bool $system = false): void
    {
        DB::table('audit_logs')->insert([
            'actor_id' => $system ? null : $user->id, 'action' => $event, 'subject_type' => 'user',
            'subject_identifier' => (string) $user->id, 'context' => json_encode((object) $context, JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
