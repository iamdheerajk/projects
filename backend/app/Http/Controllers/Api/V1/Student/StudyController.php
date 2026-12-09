<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Services\StudentLearning;
use App\Services\Video\Playback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StudyController
{
    public function __construct(private StudentLearning $learning) {}

    public function library(Request $request): JsonResponse
    {
        $tab = $request->validate(['tab' => ['nullable', 'in:enrolled,in-progress,completed'], 'page' => ['nullable', 'integer', 'between:1,10000']])['tab'] ?? 'enrolled';
        $query = DB::table('enrollments')->join('courses', 'courses.id', '=', 'enrollments.course_id')
            ->where('enrollments.user_id', $request->user()->id)->whereIn('enrollments.status', ['active', 'completed'])
            ->select('enrollments.id', 'enrollments.status', 'enrollments.course_id', 'courses.slug', 'courses.title', 'courses.summary');
        if ($tab === 'completed') {
            $query->where('enrollments.status', 'completed');
        } elseif ($tab === 'in-progress') {
            $query->where('enrollments.status', 'active')->whereExists(fn ($q) => $q->from('lesson_progress')
                ->whereColumn('lesson_progress.enrollment_id', 'enrollments.id'));
        }
        $page = $query->orderByDesc('enrollments.updated_at')->orderByDesc('enrollments.id')->paginate(12);
        $page->through(fn ($entry) => $this->learning->libraryEntry($request->user()->id, $entry));

        return $this->result(['entries' => $page]);
    }

    public function lesson(Request $request, int $lesson): JsonResponse
    {
        [$row, $enrollment] = $this->learning->requireLesson($request->user(), $lesson);
        $progress = DB::table('lesson_progress')->where('enrollment_id', $enrollment->id)->where('lesson_id', $lesson)->first();
        $lessons = $this->learning->lessons($row->course_id)->get(['lessons.id', 'lessons.title']);

        return $this->result([
            'lesson' => ['id' => $row->id, 'title' => $row->title, 'body' => $row->body, 'video' => $row->video_asset_id !== null],
            'course' => DB::table('courses')->where('id', $row->course_id)->first(['title', 'slug']),
            'lessons' => $lessons, 'progress' => $this->learning->progress($enrollment, $row->course_id),
            'position_seconds' => $progress?->position_seconds ?? 0,
            'resources' => DB::table('lesson_resources')->where('lesson_id', $lesson)->orderBy('position')->get(['id', 'title']),
        ]);
    }

    public function start(Request $request, int $lesson): JsonResponse
    {
        $user = $request->user();
        $session = DB::transaction(function () use ($user, $lesson): int {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            [, $enrollment] = $this->learning->requireLesson($user, $lesson);
            $active = DB::table('learning_sessions')->whereIn('enrollment_id', DB::table('enrollments')
                ->where('user_id', $user->id)->select('id'))->whereNull('ended_at')->orderByDesc('id')->get();
            $existing = $active->first(fn ($row) => (int) $row->lesson_id === $lesson && Carbon::parse($row->started_at)->gt(now()->subMinutes(30)));
            if ($existing) {
                return $existing->id;
            }
            if ($active->isNotEmpty()) {
                DB::table('learning_sessions')->whereIn('id', $active->pluck('id'))->update(['ended_at' => DB::raw('started_at'), 'updated_at' => now()]);
            }
            DB::table('lesson_progress')->insertOrIgnore([
                'enrollment_id' => $enrollment->id, 'lesson_id' => $lesson, 'position_seconds' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('lesson_progress')->where('enrollment_id', $enrollment->id)->where('lesson_id', $lesson)->update(['updated_at' => now()]);
            DB::table('enrollments')->where('id', $enrollment->id)->update(['updated_at' => now()]);

            return DB::table('learning_sessions')->insertGetId([
                'enrollment_id' => $enrollment->id, 'lesson_id' => $lesson, 'started_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }, attempts: 3);

        return $this->result(['session_id' => $session]);
    }

    public function save(Request $request, int $lesson): JsonResponse
    {
        $fields = $request->validate([
            'session_id' => ['required', 'integer'], 'position_seconds' => ['required', 'integer', 'between:0,86400'],
            'complete' => ['required', 'boolean'],
        ]);
        $user = $request->user();
        $result = DB::transaction(function () use ($user, $lesson, $fields): array {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            [$row, $enrollment] = $this->learning->requireLesson($user, $lesson);
            $session = DB::table('learning_sessions')->where('enrollment_id', $enrollment->id)->where('lesson_id', $lesson)->find($fields['session_id']);
            abort_unless($session, 404);
            // A replay of a closed session must not overwrite newer progress.
            if ($session->ended_at) {
                return $this->learning->progress($enrollment, $row->course_id);
            }
            $start = Carbon::parse($session->started_at);
            $end = $start->copy()->addMinutes(30)->min(now());
            DB::table('learning_sessions')->where('id', $session->id)->update(['ended_at' => $end, 'updated_at' => now()]);
            $position = (int) $fields['position_seconds'];
            $videoDuration = $row->video_asset_id ? DB::table('video_assets')->where('id', $row->video_asset_id)->value('duration_seconds') : null;
            $query = DB::table('lesson_progress')->where('enrollment_id', $enrollment->id)->where('lesson_id', $lesson);
            $progress = $query->first();
            $query->update([
                'position_seconds' => $row->video_asset_id ? min($position, $videoDuration ?? 86400) : 0,
                'completed_at' => $progress?->completed_at ?? ($fields['complete'] ? now() : null), 'updated_at' => now(),
            ]);
            $result = $this->learning->progress($enrollment, $row->course_id);
            DB::table('enrollments')->where('id', $enrollment->id)->update([
                'status' => $result['total'] > 0 && $result['completed'] === $result['total'] ? 'completed' : $enrollment->status,
                'updated_at' => now(),
            ]);

            return $result;
        }, attempts: 3);

        return $this->result(['progress' => $result]);
    }

    public function resource(Request $request, int $lesson, int $resource): BinaryFileResponse
    {
        [$row] = $this->learning->requireLesson($request->user(), $lesson);
        $key = DB::table('lesson_resources')->where('lesson_id', $lesson)->where('id', $resource)->value('storage_key');

        return $this->file($key, 'courses/'.$row->course_id.'/resources/', true);
    }

    public function video(Request $request, int $lesson): BinaryFileResponse
    {
        [$row] = $this->learning->requireLesson($request->user(), $lesson);
        $key = DB::table('video_assets')->where('status', 'ready')->where('delivery', 'local')->where('id', $row->video_asset_id)->value('storage_key');

        return $this->file($key, 'course-videos/', false);
    }

    public function playback(Request $request, int $lesson, Playback $playback): JsonResponse
    {
        [$row] = $this->learning->requireLesson($request->user(), $lesson);
        $asset = DB::table('video_assets')->find($row->video_asset_id);
        abort_unless($asset, 404);

        return $this->result($playback->source($asset, url('/api/v1/student/lessons/'.$lesson.'/video')));
    }

    public function playbackSample(Request $request, int $lesson): JsonResponse
    {
        [$row] = $this->learning->requireLesson($request->user(), $lesson);
        abort_unless($row->video_asset_id, 404);
        $fields = $request->validate([
            'id' => ['required', 'uuid'], 'startup_ms' => ['nullable', 'integer', 'between:0,3600000'],
            'played_ms' => ['required', 'integer', 'between:0,86400000'],
            'buffering_ms' => ['required', 'integer', 'between:0,86400000'], 'failed' => ['required', 'boolean'],
        ]);
        DB::table('video_playback_samples')->insertOrIgnore($fields + [
            'video_asset_id' => $row->video_asset_id, 'created_at' => now(),
        ]);

        return $this->result(['accepted' => true]);
    }

    private function file(?string $key, string $prefix, bool $attachment): BinaryFileResponse
    {
        $disk = Storage::disk('local');
        abort_unless($key && str_starts_with($key, $prefix) && $disk->exists($key), 404);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        $path = $disk->path($key);

        return $attachment ? response()->download($path, null, $headers) : response()->file($path, $headers);
    }

    private function result(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
