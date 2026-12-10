<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\AutomationOccurred;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuthAudit;
use App\Services\Automation\Preferences;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function csrf(Request $request): JsonResponse
    {
        return $this->result(['token' => $request->session()->token()]);
    }

    public function register(Request $request): JsonResponse
    {
        $request->merge(['email' => Str::lower(is_string($request->email) ? $request->email : '')]);
        $credentials = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:254', 'unique:users,email'],
            'password' => [...$this->passwordRules(), Password::min(12)],
            'terms' => ['required', 'accepted'],
            'academy_updates' => ['sometimes', 'boolean'],
        ]);

        try {
            $user = DB::transaction(function () use ($credentials): User {
                $user = User::create(collect($credentials)->only(['name', 'email', 'password'])->all());
                app(AccessControl::class)->grant($user, 'student');
                app(AuthAudit::class)->record($user, 'auth.registered');
                if ($credentials['academy_updates'] ?? false) {
                    app(Preferences::class)->change($user->id, 'in_app', 'academy_updates', true);
                }
                event(new AutomationOccurred('student.registered', (string) $user->id, $user->id));

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'An account already uses this email.']);
        }

        Auth::login($user);
        $request->session()->regenerate();

        $request->session()->put('credential_epoch', $user->credential_epoch);
        RecoveryController::sendVerification($user);

        return $this->result(['name' => $user->name], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email:rfc', 'max:254'],
            'password' => $this->passwordRules(),
        ]);
        $credentials['email'] = Str::lower($credentials['email']);
        $credentials['suspended_at'] = null;

        if (! Auth::attempt($credentials)) {
            return $this->result(['authenticated' => false], 401);
        }

        $request->session()->regenerate();

        $request->session()->put('credential_epoch', $request->user()->credential_epoch);
        app(AuthAudit::class)->record($request->user(), 'auth.login');

        return $this->result(['name' => $request->user()->name, 'verified' => $request->user()->hasVerifiedEmail()]);
    }

    public function show(Request $request): JsonResponse
    {
        return $request->user()
            ? $this->result(['name' => $request->user()->name, 'verified' => $request->user()->hasVerifiedEmail()])
            : $this->result(['authenticated' => false], 401);
    }

    public function logout(Request $request): JsonResponse
    {
        if ($request->user()) {
            app(AuthAudit::class)->record($request->user(), 'auth.logout');
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->result(['authenticated' => false]);
    }

    private function passwordRules(): array
    {
        return ['bail', 'required', 'string', function (string $attribute, string $password, Closure $fail): void {
            if (strlen($password) > 72 || str_contains($password, "\0")) {
                $fail('Use a password no longer than 72 bytes without null characters.');
            }
        }];
    }

    private function result(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status)->header('Cache-Control', 'no-store');
    }
}
