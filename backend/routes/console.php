<?php

use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuthAudit;
use App\Services\Engagement\Engagement;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('academy:grant-role {email} {role}', function (string $email, string $role): int {
    if (! array_key_exists($role, AccessControl::ROLES)) {
        $this->error('Unknown Academy role.');

        return 1;
    }
    $user = User::query()->where('email', Str::lower($email))->first();
    if (! $user?->hasVerifiedEmail()) {
        $this->error('A verified Academy account is required.');

        return 1;
    }

    DB::transaction(function () use ($user, $role): void {
        app(AccessControl::class)->grant($user, $role);
        app(AuthAudit::class)->record($user, 'auth.role_granted', ['role' => $role], system: true);
    });
    $this->info('Role grant recorded.');

    return 0;
})->purpose('Grant an Academy role from a trusted server console');

Schedule::command('commerce:reconcile')->everyFiveMinutes()->withoutOverlapping(10);

Artisan::command('engagement:remind', function (Engagement $engagement): void {
    $sent = 0;
    DB::table('notification_preferences')->where('channel', 'in_app')->where('topic', 'learning_recovery')
        ->where('enabled', true)->select('id', 'user_id')
        ->chunkById(200, function ($preferences) use ($engagement, &$sent): void {
            foreach ($preferences as $preference) {
                $sent += (int) $engagement->sendReminder($preference->user_id);
            }
        });
    $this->info("Learning reminders added: {$sent}");
})->purpose('Deliver opted-in in-app learning reminders');

Schedule::command('engagement:remind')->dailyAt('09:00')->withoutOverlapping(60);
