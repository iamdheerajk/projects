<?php

namespace App\Services\Automation;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class Preferences
{
    public const PURPOSES = ['academy_updates', 'learning_recovery', 'marketing'];

    public function __construct(private Audience $audience) {}

    public function change(int $user, string $channel, string $purpose, bool $enabled): void
    {
        DB::transaction(function () use ($user, $channel, $purpose, $enabled): void {
            User::query()->lockForUpdate()->findOrFail($user);
            if ($enabled === $this->audience->consent($user, $channel, $purpose)) {
                return;
            }
            DB::table('notification_preferences')->upsert([
                'user_id' => $user, 'channel' => $channel, 'topic' => $purpose, 'enabled' => $enabled,
                'created_at' => now(), 'updated_at' => now(),
            ], ['user_id', 'channel', 'topic'], ['enabled', 'updated_at']);
            DB::table('communication_consents')->insert([
                'user_id' => $user, 'channel' => $channel, 'purpose' => $purpose, 'granted' => $enabled,
                'recorded_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($purpose === 'learning_recovery' && $enabled) {
                $state = DB::table('automation_student_states')->where('user_id', $user)->where('inactive', true)->first();
                if ($state) {
                    DB::table('automation_events')->where('operation_key', "student.inactive:$user:$state->sequence")
                        ->where('created_at', '>=', now()->subDays(2))->update(['processed_at' => null]);
                }
            }
        }, attempts: 3);
    }

    public function read(int $user): array
    {
        $settings = DB::table('automation_contact_settings')->where('user_id', $user)->first();

        return [
            'quiet_start' => $settings->quiet_start ?? 21, 'quiet_end' => $settings->quiet_end ?? 8,
            'choices' => DB::table('notification_preferences')->where('user_id', $user)->whereIn('topic', self::PURPOSES)
                ->get(['channel', 'topic', 'enabled']),
        ];
    }
}
