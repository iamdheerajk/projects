<?php

use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuthAudit;
use App\Services\Automation\Collector;
use App\Services\Automation\Dispatcher;
use App\Services\Career\Publication;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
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

Artisan::command('engagement:remind', function (Collector $collector, Dispatcher $dispatcher): void {
    $collector->collect(engagementOnly: true);
    $dispatcher->run();
})->purpose('Collect and dispatch learning recovery reminders');

Artisan::command('automation:collect', function (Collector $collector): void {
    $collector->collect();
})->purpose('Record due automation and engagement events');

Artisan::command('automation:dispatch', function (Dispatcher $dispatcher): void {
    $dispatcher->run();
})->purpose('Expand the automation outbox and deliver the next due batch');

Schedule::command('automation:collect')->cron(config('automation.collect_cron'))->withoutOverlapping(15);
Schedule::command('automation:dispatch')->cron(config('automation.dispatch_cron'))->withoutOverlapping(10);

Artisan::command('automation:bind-contact {user} {channel}', function (int $user, string $channel): int {
    if (! in_array($channel, ['whatsapp', 'mobile_push'], true) || ! User::query()->find($user)?->hasVerifiedEmail()) {
        $this->error('A verified learner and a supported channel are required.');

        return 1;
    }
    $contact = (string) $this->secret('Enter the verified WhatsApp number or provider subscriber ID');
    if (! preg_match($channel === 'whatsapp' ? '/^\+[1-9][0-9]{7,14}$/D' : '/^[a-zA-Z0-9:_-]{10,250}$/D', $contact)) {
        $this->error('The contact format is invalid.');

        return 1;
    }
    DB::transaction(function () use ($user, $channel, $contact): void {
        User::query()->lockForUpdate()->findOrFail($user);
        DB::table('automation_contacts')->upsert([
            'user_id' => $user, 'channel' => $channel, 'value' => Crypt::encryptString($contact),
        ], ['user_id', 'channel'], ['value']);
    });
    $this->info('Contact saved. Delivery requires channel consent.');

    return 0;
})->purpose('Bind a verified external contact from the trusted console');

Artisan::command('career:publish', function (Publication $publication): void {
    $publication->run();
})->purpose('Release due Career Studio content');

Schedule::command('career:publish')->everyMinute()->withoutOverlapping(5);
