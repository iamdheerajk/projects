<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\AutomationOccurred;
use App\Models\User;
use App\Services\AuthAudit;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class RecoveryController
{
    public function verify(Request $request, int $id, string $hash): Response
    {
        $verified = DB::transaction(function () use ($id, $hash): ?User {
            $user = User::query()->lockForUpdate()->findOrFail($id);
            abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

            if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
                app(AuthAudit::class)->record($user, 'auth.email_verified');
                event(new AutomationOccurred('student.verified', (string) $user->id, $user->id));

                return $user;
            }

            return null;
        });
        if ($verified) {
            event(new Verified($verified));
        }

        $web = config('academy.web_url');
        if ($web && ! $request->expectsJson()) {
            return redirect()->away(rtrim($web, '/').'/verify-email/?verified=1')
                ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
        }

        return $this->result(['verified' => true]);
    }

    public function resend(Request $request): JsonResponse
    {
        self::sendVerification($request->user());

        return $this->result(['received' => true], 202);
    }

    public static function sendVerification(User $user): void
    {
        if (! $user->hasVerifiedEmail()) {
            rescue(fn () => $user->sendEmailVerificationNotification());
        }
    }

    public function forgot(Request $request): JsonResponse
    {
        $values = $request->validate(['email' => ['required', 'email:rfc', 'max:254']]);
        abort_unless(config('academy.web_url'), 503);
        rescue(fn () => Password::sendResetLink(['email' => Str::lower($values['email'])]));

        return $this->result(['received' => true], 202);
    }

    public function reset(Request $request): JsonResponse
    {
        $values = $request->validate([
            'email' => ['required', 'email:rfc', 'max:254'],
            'token' => ['required', 'string', 'max:128'],
            'password' => ['bail', 'required', 'string', 'confirmed', PasswordRule::min(12), function ($attribute, $value, $fail): void {
                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    $fail('Use a password no longer than 72 bytes without null characters.');
                }
            }],
        ]);
        $values['email'] = Str::lower($values['email']);

        $resetUser = DB::transaction(function () use ($values): ?User {
            $locked = User::query()->where('email', $values['email'])->lockForUpdate()->first();
            if (! $locked) {
                return null;
            }

            $status = Password::reset($values, function (User $user, string $password) use ($locked): void {
                $user->forceFill(['password' => $password, 'credential_epoch' => $locked->credential_epoch + 1]);
                $user->setRememberToken(Str::random(60));
                $user->save();
                $user->tokens()->delete();
                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $user->id)->delete();
                }
                app(AuthAudit::class)->record($user, 'auth.password_reset', system: true);
            });

            return $status === Password::PASSWORD_RESET ? $locked : null;
        });

        if (! $resetUser) {
            throw ValidationException::withMessages(['token' => 'This reset link is invalid or expired.']);
        }
        event(new PasswordReset($resetUser->refresh()));

        return $this->result(['reset' => true]);
    }

    private function result(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status)->header('Cache-Control', 'no-store');
    }
}
