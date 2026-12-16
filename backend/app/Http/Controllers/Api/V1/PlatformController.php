<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\CourseResource;
use App\Http\Resources\ProfileResource;
use App\Models\Course;
use App\Models\Profile;
use App\Models\User;
use App\Services\AuthAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class PlatformController
{
    public function courses(Request $request): AnonymousResourceCollection
    {
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'between:1,10000'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ]);

        return CourseResource::collection(Course::query()
            ->where('status', 'published')->where('published_at', '<=', now())
            ->orderByDesc('published_at')->orderBy('id')
            ->paginate((int) ($input['per_page'] ?? 20))->withQueryString());
    }

    public function issueToken(Request $request): JsonResponse
    {
        $input = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', 'max:72'],
            'device_name' => ['required', 'string', 'max:80'],
        ]);

        $guard = Auth::guard('web');
        $password = $input['password'];
        abort_if(strlen($password) > 72 || str_contains($password, "\0"), 401);
        abort_unless($guard->once(['email' => Str::lower($input['email']), 'password' => $password]), 401);

        $authenticated = $guard->user();
        $token = DB::transaction(function () use ($authenticated, $input) {
            $user = User::query()->lockForUpdate()->findOrFail($authenticated->id);
            abort_unless($user->credential_epoch === $authenticated->credential_epoch, 401);
            abort_unless($user->hasVerifiedEmail() && ! $user->suspended_at, 403);

            $abilities = ['profile:read'];
            if ($user->can('onboarding.manage-own')) {
                $abilities[] = 'learner:access';
            }
            $token = $user->createToken($input['device_name'], $abilities, now()->addDays(30));
            app(AuthAudit::class)->record($user, 'auth.mobile_token_issued');

            return $token;
        });

        return response()->json(['data' => [
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at->toISOString(),
        ]], 201)->header('Cache-Control', 'no-store');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'id' => $user->id,
            'name' => $user->name,
            'profile' => $user->profile ? new ProfileResource($user->profile) : null,
        ]])->header('Cache-Control', 'no-store');
    }

    public function profile(Profile $profile): JsonResponse
    {
        Gate::authorize('view', $profile);

        return (new ProfileResource($profile))->response()->header('Cache-Control', 'no-store');
    }

    public function revokeToken(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();
        app(AuthAudit::class)->record($request->user(), 'auth.mobile_token_revoked');

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}
