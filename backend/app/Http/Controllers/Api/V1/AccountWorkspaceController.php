<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ProfileResource;
use App\Services\AuthAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AccountWorkspaceController
{
    public function announcements(): JsonResponse
    {
        Gate::authorize('onboarding.manage-own');

        return $this->result(DB::table('announcements')->whereNotNull('published_at')->where('published_at', '<=', now())
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderByDesc('published_at')->orderByDesc('id')->limit(15)->get(['id', 'title', 'body', 'published_at'])->all());
    }

    public function access(string $portal): JsonResponse
    {
        $permission = match ($portal) {
            'admin' => 'portal.admin',
            'instructor' => 'portal.instructor',
            'student' => 'onboarding.manage-own',
            'mentor' => 'portal.mentor',
            'projects' => 'portal.projects',
            'provider' => 'portal.provider',
            default => abort(404),
        };
        if ($portal !== 'projects' || ! request()->user()?->can('portal.admin')) {
            Gate::authorize($permission);
        }

        return $this->result(['allowed' => true]);
    }

    public function settings(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->result([
            'profile' => $user->profile ? new ProfileResource($user->profile) : null,
            'onboarding' => $user->can('onboarding.manage-own') ? $this->onboardingData($user->id) : null,
            'portals' => array_values(array_keys(array_filter([
                'student' => $user->can('onboarding.manage-own'),
                'instructor' => $user->can('portal.instructor'),
                'admin' => $user->can('portal.admin'),
                'mentor' => $user->can('portal.mentor'),
                'projects' => $user->can('portal.projects'),
            ]))),
        ]);
    }

    public function profile(Request $request): JsonResponse
    {
        $attributes = $request->validate([
            'display_name' => ['required', 'string', 'max:100'],
            'locale' => ['required', Rule::in(['en'])],
            'timezone' => ['required', 'timezone'],
        ]);
        $user = $request->user();
        DB::transaction(function () use ($user, $attributes): void {
            $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $user->profile()->updateOrCreate([], $attributes);
            app(AuthAudit::class)->record($user, 'auth.profile_updated');
        });

        return $this->result(['saved' => true]);
    }

    public function onboarding(Request $request): JsonResponse
    {
        Gate::authorize('onboarding.manage-own');
        $data = $request->validate([
            'interests' => ['sometimes', 'nullable', 'array', 'list', 'max:6'],
            'interests.*' => ['required', 'distinct', Rule::in(['web', 'programming', 'design', 'developer-tools', 'projects', 'career'])],
            'career_goal' => ['sometimes', 'nullable', 'string', 'max:240'],
            'skill_level' => ['sometimes', 'nullable', Rule::in(['beginner', 'intermediate', 'advanced'])],
            'schedule' => ['sometimes', 'nullable', Rule::in(['weekdays', 'weekends', 'flexible'])],
            'daily_minutes' => ['sometimes', 'nullable', 'integer', 'between:5,240'],
        ]);
        if (array_key_exists('interests', $data) && $data['interests'] !== null) {
            $data['interests'] = json_encode($data['interests'], JSON_THROW_ON_ERROR);
        }
        $user = $request->user();

        DB::transaction(function () use ($user, $data): void {
            $now = now();
            $values = $data + ['updated_at' => $now, 'completed_at' => $now];
            DB::table('student_onboarding')->upsert(
                $values + ['user_id' => $user->id, 'created_at' => $now], ['user_id'], array_keys($values),
            );
            app(AuthAudit::class)->record($user, 'auth.onboarding_completed');
        });

        return $this->result(['saved' => true, 'onboarding' => $this->onboardingData($user->id)]);
    }

    public function sessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $sessions = $this->sessionRows()->where('user_id', $user->id)
            ->where('last_activity', '>=', now()->subMinutes(config('session.lifetime'))->timestamp)
            ->orderByDesc('last_activity')->limit(30)->get(['id', 'last_activity']);

        return $this->result(['sessions' => $sessions->map(fn ($row) => [
            'current' => $row->id === $request->session()->getId(),
            'last_active_at' => now()->setTimestamp($row->last_activity)->toISOString(),
        ])->all(), 'mobile_tokens' => $user->tokens()->where('expires_at', '>', now())->count()]);
    }

    public function revokeOtherSessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->sessionRows()->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        app(AuthAudit::class)->record($user, 'auth.other_sessions_revoked');

        return $this->result(['revoked' => true]);
    }

    public function revokeMobileTokens(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();
        app(AuthAudit::class)->record($request->user(), 'auth.all_mobile_tokens_revoked');

        return $this->result(['revoked' => true]);
    }

    private function sessionRows()
    {
        abort_unless(config('session.driver') === 'database', 409);

        return DB::connection(config('session.connection'))->table(config('session.table'));
    }

    private function onboardingData(int $user): array
    {
        $row = DB::table('student_onboarding')->where('user_id', $user)->first();

        return [
            'interests' => $row?->interests ? json_decode($row->interests, true, flags: JSON_THROW_ON_ERROR) : [],
            'career_goal' => $row?->career_goal,
            'skill_level' => $row?->skill_level,
            'schedule' => $row?->schedule,
            'daily_minutes' => $row?->daily_minutes,
            'completed' => $row?->completed_at !== null,
        ];
    }

    private function result(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
