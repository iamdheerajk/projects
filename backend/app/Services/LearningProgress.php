<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LearningProgress
{
    public function __construct(private StudentLearning $learning, private LessonCompletion $completion) {}

    public function start(User $user, int $lesson, ?string $key): object
    {
        return DB::transaction(function () use ($user, $lesson, $key): object {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            [$row, $enrollment] = $this->learning->requireLesson($user, $lesson);
            $active = DB::table('learning_sessions')->whereIn('enrollment_id', DB::table('enrollments')
                ->where('user_id', $user->id)->select('id'))->whereNull('ended_at');
            $same = DB::table('learning_sessions')->where('enrollment_id', $enrollment->id)->where('lesson_id', $lesson)
                ->where('client_key', $key);
            if (! $key) {
                $same->whereNull('ended_at')->where('started_at', '>', now()->subMinutes(30));
            }
            $existing = $same->latest('id')->first();
            if ($existing) {
                return $existing;
            }
            $active->update(['ended_at' => DB::raw('COALESCE(last_activity_at, started_at)'), 'updated_at' => now()]);
            DB::table('lesson_progress')->insertOrIgnore([
                'enrollment_id' => $enrollment->id, 'lesson_id' => $lesson, 'position_seconds' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('lesson_progress')->where('enrollment_id', $enrollment->id)->where('lesson_id', $lesson)->update(['updated_at' => now()]);
            DB::table('enrollments')->where('id', $enrollment->id)->update(['updated_at' => now()]);
            $id = DB::table('learning_sessions')->insertGetId([
                'enrollment_id' => $enrollment->id, 'lesson_id' => $lesson, 'client_key' => $key, 'study_video_id' => $row->video_asset_id,
                'started_at' => now(), 'last_activity_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return DB::table('learning_sessions')->find($id);
        }, attempts: 3);
    }

    public function save(User $user, int $lessonId, array $fields): array
    {
        return DB::transaction(function () use ($user, $lessonId, $fields): array {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            [$lesson, $enrollment] = $this->learning->requireLesson($user, $lessonId);
            $session = DB::table('learning_sessions')->where('enrollment_id', $enrollment->id)->where('lesson_id', $lessonId)->find($fields['session_id']);
            abort_unless($session, 404);
            $sequence = $fields['sequence'] ?? 1;
            abort_if($session->client_key && ! isset($fields['sequence']), 422);
            if ($session->ended_at || $sequence <= $session->last_sequence) {
                return ['accepted' => false, 'closed' => (bool) $session->ended_at,
                    'progress' => $this->learning->progress($enrollment, $lesson->course_id)];
            }
            $now = now();
            $start = Carbon::parse($session->started_at);
            $last = Carbon::parse($session->last_activity_at ?? $session->started_at);
            $query = DB::table('learning_sessions')->where('id', $session->id);
            if ($session->client_key && ($last->lt($now->copy()->subMinutes(10)) || (int) $lesson->video_asset_id !== (int) $session->study_video_id)) {
                $query->update(['ended_at' => $last, 'updated_at' => $now]);

                return ['accepted' => false, 'closed' => true, 'progress' => $this->learning->progress($enrollment, $lesson->course_id)];
            }
            $row = DB::table('lesson_progress')->where('enrollment_id', $enrollment->id)->where('lesson_id', $lessonId);
            $progress = $row->first();
            $asset = $lesson->video_asset_id ? DB::table('video_assets')->where('status', 'ready')->find($lesson->video_asset_id) : null;
            $duration = $this->completion->durationMs($asset);
            $intervals = $this->boundedIntervals($fields['intervals'] ?? [], $duration);
            $reported = array_sum(array_map(fn ($range) => $range[1] - $range[0], $intervals));
            $known = $this->completion->intervals($lesson, $progress);
            $merged = self::merge([...$known, ...$intervals]);
            $length = fn ($ranges) => array_sum(array_map(fn ($range) => $range[1] - $range[0], $ranges));
            $added = $length($merged) - $length($known);
            // Browser observations are bounded by real elapsed time at the supported 2× speed.
            $budget = max(0, ($now->timestamp - $start->timestamp) * 2000 + 2000 - (int) $session->watched_ms);
            if ($added > $budget || $reported > 180_000 || count($merged) > 2500) {
                throw ValidationException::withMessages(['intervals' => 'Playback coverage exceeds the available study time.']);
            }
            $ended = ! $session->client_key || ($fields['end'] ?? false);
            $query->update([
                'last_sequence' => $sequence, 'watched_ms' => $session->watched_ms + $added,
                'last_activity_at' => $now, 'updated_at' => $now,
                'ended_at' => $ended ? ($session->client_key ? $now : $start->copy()->addMinutes(30)->min($now)) : null,
            ]);
            if ($session->client_key) {
                $observed = min(35, (int) ($fields['active_seconds'] ?? 0), $now->timestamp - $last->timestamp);
                if ($observed > 0) {
                    DB::table('learning_activity')->insert([
                        'learning_session_id' => $session->id, 'started_at' => $now->copy()->subSeconds($observed), 'ended_at' => $now,
                    ]);
                }
            }
            $position = $lesson->video_asset_id ? min((int) $fields['position_seconds'], intdiv($duration + 999, 1000) ?: 86400) : 0;
            $row->update([
                'position_seconds' => $position,
                'watched_asset_id' => $asset?->id, 'watched_intervals' => $asset ? json_encode($merged, JSON_THROW_ON_ERROR) : null,
                'reading_confirmed_at' => $progress?->reading_confirmed_at ?? (! $lesson->video_asset_id && ($fields['complete'] ?? false) ? $now : null),
                'updated_at' => $now,
            ]);

            return ['accepted' => true, 'closed' => $ended, 'position_seconds' => $position] + $this->completion->reconcile($lesson, $enrollment);
        }, attempts: 3);
    }

    private function boundedIntervals(array $ranges, int $duration): array
    {
        $intervals = [];
        foreach ($ranges as [$start, $end]) {
            $end = min((int) $end, $duration);
            if ($end > $start) {
                $intervals[] = [(int) $start, $end];
            }
        }

        return self::merge($intervals);
    }

    private static function merge(array $intervals): array
    {
        usort($intervals, fn ($a, $b) => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($intervals as [$start, $end]) {
            $last = array_key_last($merged);
            if ($last !== null && $start <= $merged[$last][1]) {
                $merged[$last][1] = max($end, $merged[$last][1]);
            } else {
                $merged[] = [$start, $end];
            }
        }

        return $merged;
    }
}
