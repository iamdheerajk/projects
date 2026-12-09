<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Services\StudentLearning;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class FocusController
{
    public function show(Request $request): JsonResponse
    {
        return $this->change($request, app(StudentLearning::class), true);
    }

    public function change(Request $request, StudentLearning $learning, bool $read = false): JsonResponse
    {
        $fields = $read ? [] : $request->validate([
            'action' => ['required', 'in:start,pause,resume,stop'],
            'minutes' => ['sometimes', 'integer', 'between:1,120'],
            'goal' => ['nullable', 'string', 'max:180'], 'lesson_id' => ['nullable', 'integer', 'min:1'],
            'id' => ['sometimes', 'integer', 'min:1'], 'revision' => ['sometimes', 'integer', 'min:1'],
            'client_key' => ['nullable', 'uuid'],
        ]);
        $user = $request->user();

        return DB::transaction(function () use ($fields, $user, $learning): JsonResponse {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $query = DB::table('focus_sessions')->where('user_id', $user->id);
            $active = (clone $query)->whereNull('ended_at')->latest('id')->first();
            $now = now();
            $left = $active ? $this->remaining($active, $now) : 0;
            if ($active && ($left === 0 || ($active->paused_at && Carbon::parse($active->paused_at)->lte($now->copy()->subDay())))) {
                $end = $active->paused_at ?? Carbon::parse($active->running_since ?? $active->started_at)->addSeconds($active->remaining_seconds);
                (clone $query)->where('id', $active->id)->update([
                    'remaining_seconds' => $left, 'ended_at' => $end, 'revision' => $active->revision + 1, 'updated_at' => $now,
                ]);
                $active = null;
            }
            $action = $fields['action'] ?? null;
            if ($action === 'start' && ! $active) {
                if (isset($fields['client_key']) && (clone $query)->where('client_key', $fields['client_key'])->exists()) {
                    $action = null;
                } else {
                    if (isset($fields['lesson_id'])) {
                        $learning->requireLesson($user, $fields['lesson_id']);
                    }
                    $target = (int) ($fields['minutes'] ?? 25) * 60;
                    $id = DB::table('focus_sessions')->insertGetId([
                        'user_id' => $user->id, 'lesson_id' => $fields['lesson_id'] ?? null, 'goal' => $fields['goal'] ?? null,
                        'target_seconds' => $target, 'remaining_seconds' => $target, 'client_key' => $fields['client_key'] ?? null,
                        'started_at' => $now, 'running_since' => $now, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                    $active = (clone $query)->find($id);
                }
            } elseif ($active && $action && $action !== 'start') {
                if ($active->client_key || isset($fields['id'])) {
                    abort_unless((int) ($fields['id'] ?? 0) === (int) $active->id && (int) ($fields['revision'] ?? 0) === (int) $active->revision, 409);
                }
                $change = match (true) {
                    $action === 'stop' => ['ended_at' => $now, 'remaining_seconds' => $left],
                    $action === 'pause' && ! $active->paused_at => ['paused_at' => $now, 'remaining_seconds' => $left],
                    $action === 'resume' && $active->paused_at => ['paused_at' => null, 'running_since' => $now],
                    default => [],
                };
                if ($change) {
                    (clone $query)->where('id', $active->id)->update($change + ['revision' => $active->revision + 1, 'updated_at' => $now]);
                    $active = $action === 'stop' ? null : (clone $query)->find($active->id);
                }
            }
            $last = $query->whereNotNull('ended_at')->latest('id')->first();

            return response()->json(['data' => [
                'started_at' => $active ? Carbon::parse($active->started_at)->toISOString() : null,
                'session' => $active ? $this->format($active, $now) : null,
                'summary' => $last ? $this->format($last, $now) : null,
                'server_time' => $now->toISOString(),
            ]])->header('Cache-Control', 'no-store');
        }, attempts: 3);
    }

    private function remaining(object $session, Carbon $now): int
    {
        if ($session->paused_at || $session->ended_at) {
            return $session->remaining_seconds;
        }

        return max(0, $session->remaining_seconds - max(0, $now->timestamp - Carbon::parse($session->running_since ?? $session->started_at)->timestamp));
    }

    private function format(object $session, Carbon $now): array
    {
        $left = $this->remaining($session, $now);

        return ['id' => $session->id, 'revision' => $session->revision, 'goal' => $session->goal, 'lesson_id' => $session->lesson_id,
            'remaining_seconds' => $left, 'target_seconds' => $session->target_seconds,
            'focus_seconds' => $session->target_seconds - $left, 'paused' => (bool) $session->paused_at,
            'ended_at' => $session->ended_at ? Carbon::parse($session->ended_at)->toISOString() : null];
    }
}
