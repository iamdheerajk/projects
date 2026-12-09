<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
        ]);

        try {
            $user = User::create(collect($credentials)->only(['name', 'email', 'password'])->all());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'An account already uses this email.']);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return $this->result(['name' => $user->name], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email:rfc', 'max:254'],
            'password' => $this->passwordRules(),
        ]);
        $credentials['email'] = Str::lower($credentials['email']);

        if (! Auth::attempt($credentials)) {
            return $this->result(['authenticated' => false], 401);
        }

        $request->session()->regenerate();

        return $this->result(['name' => $request->user()->name]);
    }

    public function show(Request $request): JsonResponse
    {
        return $request->user()
            ? $this->result(['name' => $request->user()->name])
            : $this->result(['authenticated' => false], 401);
    }

    public function logout(Request $request): JsonResponse
    {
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
