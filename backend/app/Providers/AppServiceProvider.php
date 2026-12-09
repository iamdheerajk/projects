<?php

namespace App\Providers;

use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach (array_unique(array_merge(...array_values(AccessControl::ROLES))) as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->hasVerifiedEmail() && ! $user->suspended_at
                && app(AccessControl::class)->allows($user, $permission));
        }

        ResetPassword::createUrlUsing(function (User $user, string $token): string {
            return rtrim(config('academy.web_url'), '/').'/reset-password/#'.http_build_query([
                'token' => $token, 'email' => $user->email,
            ], '', '&', PHP_QUERY_RFC3986);
        });
    }
}
