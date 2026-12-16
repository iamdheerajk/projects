<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Services\LearningProgress;
use App\Services\LessonCompletion;
use App\Services\StudentLearning;
use App\Services\Video\Playback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

    public function lesson(Request $request, int $lesson, LessonCompletion $completion): JsonResponse
    {
        [$row, $enrollment] = $this->learning->requireLesson($request->user(), $lesson);
        $saved = DB::table('lesson_progress')->where('enrollment_id', $enrollment->id)->where('lesson_id', $lesson)->first();
        $progress = $this->learning->progress($enrollment, $row->course_id);
        $lessons = $this->learning->lessons($row->course_id)->get(['lessons.id', 'lessons.title', 'lessons.module_id']);
        $groups = $lessons->groupBy('module_id');
        $modules = DB::table('modules')->where('course_id', $row->course_id)->orderBy('position')->get(['id', 'title'])
            ->map(function ($module) use ($groups, $progress): array {
                $items = $groups->get($module->id, collect())->values();

                return (array) $module + ['lessons' => $items, 'total' => $items->count(),
                    'completed' => $items->whereIn('id', $progress['completed_ids'])->count()];
            })->filter(fn ($module) => $module['total'] > 0)->values();

        return $this->result([
            'lesson' => ['id' => $row->id, 'title' => $row->title, 'body' => $row->body, 'video' => $row->video_asset_id !== null, 'module_id' => $row->module_id],
            'course' => DB::table('courses')->where('id', $row->course_id)->first(['title', 'slug']),
            'lessons' => $lessons, 'modules' => $modules, 'progress' => $progress,
            'position_seconds' => $saved?->position_seconds ?? 0,
            'last_activity_at' => $saved?->updated_at,
            'completion' => $completion->evidence($row, $enrollment, $saved),
            'resources' => DB::table('lesson_resources')->where('lesson_id', $lesson)->orderBy('position')->get(['id', 'title']),
        ]);
    }

    public function start(Request $request, int $lesson, LearningProgress $progress): JsonResponse
    {
        $key = $request->validate(['client_key' => ['nullable', 'uuid']])['client_key'] ?? null;
        $session = $progress->start($request->user(), $lesson, $key);

        return $this->result(['session_id' => $session->id, 'sequence' => $session->last_sequence,
            'closed' => (bool) $session->ended_at, 'csrf_token' => $request->hasSession() ? $request->session()->token() : null]);
    }

    public function save(Request $request, int $lesson, LearningProgress $progress): JsonResponse
    {
        $fields = $request->validate([
            'session_id' => ['required', 'integer'], 'position_seconds' => ['required', 'integer', 'between:0,86400'],
            'sequence' => ['nullable', 'integer', 'between:1,2147483647'],
            'complete' => ['sometimes', 'boolean'], 'end' => ['sometimes', 'boolean'],
            'active_seconds' => ['sometimes', 'integer', 'between:0,35'],
            'intervals' => ['sometimes', 'array', 'list', 'max:40'], 'intervals.*' => ['array', 'list', 'size:2'],
            'intervals.*.*' => ['required', 'integer', 'between:0,86400000'],
        ]);

        return $this->result($progress->save($request->user(), $lesson, $fields));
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

        return $this->result($playback->source($asset, url($request->route()->getPrefix().'/lessons/'.$lesson.'/video')));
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
