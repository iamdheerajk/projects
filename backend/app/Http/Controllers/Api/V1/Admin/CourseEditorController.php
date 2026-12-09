<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\Course;
use App\Models\User;
use App\Services\AdminAudit;
use App\Services\Assessment\QuizDefinition;
use App\Services\Video\Playback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CourseEditorController
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Course::class);
        $query = Course::query()->select('id', 'title', 'slug', 'status', 'updated_at');
        if (! $request->user()->can('portal.admin')) {
            $query->whereHas('courseInstructors', fn ($q) => $q->where('instructor_id', $request->user()->id));
        }
        $q = $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? null;
        if ($q) {
            $query->whereLike('title', '%'.$q.'%');
        }

        return $this->result($query->orderByDesc('id')->paginate(20));
    }

    public function lookups(): JsonResponse
    {
        Gate::authorize('viewAny', Course::class);

        return $this->result([
            'categories' => DB::table('categories')->orderBy('name')->limit(500)->get(['id', 'name']),
            'skills' => DB::table('skills')->orderBy('name')->limit(500)->get(['id', 'name']),
            'projects' => DB::table('projects')->whereIn('status', ['published', 'open'])->orderBy('title')->limit(200)->get(['id', 'title as name']),
            'instructors' => DB::table('users')->whereNotNull('email_verified_at')->whereNull('suspended_at')
                ->whereExists(fn ($q) => $q->from('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')
                    ->whereColumn('user_roles.user_id', 'users.id')->where('roles.slug', 'instructor')
                    ->where(fn ($valid) => $valid->whereNull('expires_at')->orWhere('expires_at', '>', now())))
                ->orderBy('name')->limit(500)->get(['id', 'name']),
            'videos' => DB::table('video_assets')->where('status', 'ready')->orderByDesc('id')->limit(500)->get(['id', 'original_name']),
        ]);
    }

    public function create(Request $request, AdminAudit $audit): JsonResponse
    {
        Gate::authorize('viewAny', Course::class);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'unique:courses,slug', 'unique:public_courses,slug'],
            'summary' => ['required', 'string', 'max:400'],
        ]);
        $id = DB::transaction(function () use ($data, $request, $audit): int {
            $id = DB::table('courses')->insertGetId($data + ['status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
            if (! $request->user()->can('portal.admin')) {
                $this->add('course_instructors', ['course_id' => $id, 'instructor_id' => $request->user()->id]);
            }
            $audit->record($request->user(), 'course.created', 'course', $id);

            return $id;
        });

        return $this->result(['id' => $id], 201);
    }

    public function show(Course $course): JsonResponse
    {
        Gate::authorize('update', $course);
        $course->load([
            'courseCategories', 'courseInstructors', 'modules' => fn ($q) => $q->orderBy('position'),
            'modules.lessons' => fn ($q) => $q->orderBy('position'),
            'modules.lessons.lessonResources', 'modules.lessons.assignments' => fn ($q) => $q->withExists('submissions'),
            'modules.lessons.assignments.rubric.rubricCriteria', 'modules.lessons.assignments.skills:id,name',
            'modules.lessons.quizzes.questions.questionOptions' => fn ($q) => $q->orderBy('position'),
        ]);
        $data = $course->toArray();
        $data['outcomes'] = $course->outcomes ? json_decode($course->outcomes, true, flags: JSON_THROW_ON_ERROR) : [];
        $data['skill_ids'] = DB::table('course_skills')->where('course_id', $course->id)->pluck('skill_id');

        return $this->result($data);
    }

    public function update(Request $request, Course $course, AdminAudit $audit): JsonResponse
    {
        Gate::authorize('update', $course);
        $action = $request->validate(['action' => ['required', Rule::in(['information', 'module', 'lesson', 'order', 'assignment', 'quiz', 'pricing', 'status'])]])['action'];
        $admin = $request->user()->can('portal.admin');
        DB::transaction(function () use ($course, $request, $action, $admin, $audit): void {
            $course = Course::query()->lockForUpdate()->findOrFail($course->id);
            Gate::authorize('update', $course);
            abort_if($action !== 'status' && ! in_array($course->status, ['draft', 'preview'], true), 409);

            match ($action) {
                'information' => $this->information($request, $course, $admin),
                'module' => $this->module($request, $course),
                'lesson' => $this->lesson($request, $course),
                'order' => $this->reorder($request, $course),
                'assignment' => $this->assignment($request, $course),
                'quiz' => $this->quiz($request, $course),
                'pricing' => $this->pricing($request, $course, $admin),
                'status' => $this->status($request, $course, $admin),
            };
            $course->touch();
            $audit->record($request->user(), 'course.'.$action, 'course', $course->id);
        }, attempts: 3);

        return $this->show($course->fresh());
    }

    private function information(Request $request, Course $course, bool $admin): void
    {
        $fields = $request->validate([
            'title' => ['required', 'string', 'max:180'], 'summary' => ['required', 'string', 'max:400'],
            'description' => ['nullable', 'string', 'max:12000'],
            'thumbnail_url' => ['nullable', 'url:http,https', 'max:2048'],
            'difficulty' => ['required', Rule::in(['beginner', 'intermediate', 'advanced'])],
            'duration_minutes' => ['nullable', 'integer', 'between:1,100000'],
            'prerequisites' => ['nullable', 'string', 'max:4000'],
            'outcomes' => ['required', 'array', 'list', 'max:20'], 'outcomes.*' => ['required', 'string', 'max:300'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'skill_ids' => ['sometimes', 'array', 'list', 'max:20'], 'skill_ids.*' => ['integer', 'distinct', 'exists:skills,id'],
            'instructor_id' => [$admin ? 'nullable' : 'prohibited', 'integer', 'exists:users,id'],
        ]);
        $course->forceFill(collect($fields)->except(['category_id', 'instructor_id', 'skill_ids', 'outcomes'])->all() + [
            'outcomes' => json_encode($fields['outcomes'], JSON_THROW_ON_ERROR),
        ])->save();
        if (array_key_exists('category_id', $fields)) {
            $this->syncSingle('course_categories', $course->id, 'category_id', $fields['category_id']);
        }
        if (isset($fields['skill_ids'])) {
            DB::table('course_skills')->where('course_id', $course->id)->delete();
            foreach ($fields['skill_ids'] as $id) {
                DB::table('course_skills')->insert(['course_id' => $course->id, 'skill_id' => $id]);
            }
        }
        if ($admin && array_key_exists('instructor_id', $fields)) {
            $currentlyAssigned = $course->courseInstructors()->pluck('instructor_id');
            if ($currentlyAssigned->isNotEmpty() && ($currentlyAssigned->count() !== 1 || (int) $currentlyAssigned->first() !== (int) $fields['instructor_id'])) {
                $request->validate(['confirm_instructor_change' => ['required', 'accepted']]);
            }
            if ($fields['instructor_id']) {
                $instructor = User::findOrFail($fields['instructor_id']);
                abort_unless($instructor->can('portal.instructor'), 422, 'The selected instructor is not eligible.');
            }
            $this->syncSingle('course_instructors', $course->id, 'instructor_id', $fields['instructor_id']);
        }
    }

    private function module(Request $request, Course $course): void
    {
        $fields = $request->validate(['module_id' => ['nullable', 'integer'], 'title' => ['required', 'string', 'max:180']]);
        $query = DB::table('modules')->where('course_id', $course->id);
        $this->saveOrdered('modules', $query, $fields['module_id'] ?? null, ['course_id' => $course->id, 'title' => $fields['title']]);
    }

    private function lesson(Request $request, Course $course): void
    {
        $fields = $request->validate([
            'module_id' => ['required', 'integer'], 'lesson_id' => ['nullable', 'integer'], 'title' => ['required', 'string', 'max:180'],
            'body' => ['nullable', 'string', 'max:40000'], 'video_asset_id' => ['nullable', 'integer', Rule::exists('video_assets', 'id')->where('status', 'ready')],
        ]);
        $this->requireModule($course, $fields['module_id']);
        $this->saveOrdered('lessons', DB::table('lessons')->where('module_id', $fields['module_id']), $fields['lesson_id'] ?? null, [
            'module_id' => $fields['module_id'], 'title' => $fields['title'], 'body' => $fields['body'] ?? null, 'video_asset_id' => $fields['video_asset_id'] ?? null,
        ]);
    }

    private function reorder(Request $request, Course $course): void
    {
        $fields = $request->validate([
            'module_id' => ['nullable', 'integer'], 'ids' => ['required', 'array', 'list', 'max:500'], 'ids.*' => ['required', 'integer', 'distinct'],
        ]);
        if (isset($fields['module_id'])) {
            $this->requireModule($course, $fields['module_id']);
            $query = DB::table('lessons')->where('module_id', $fields['module_id']);
        } else {
            $query = DB::table('modules')->where('course_id', $course->id);
        }
        $actual = (clone $query)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $submitted = collect($fields['ids'])->map(fn ($id) => (int) $id)->sort()->values()->all();
        abort_unless($actual === $submitted, 409);
        $query->increment('position', ((clone $query)->max('position') ?? 0) + count($actual) + 1);
        foreach ($fields['ids'] as $index => $id) {
            (clone $query)->where('id', $id)->update(['position' => $index + 1]);
        }
    }

    private function assignment(Request $request, Course $course): void
    {
        $fields = $request->validate([
            'lesson_id' => ['required', 'integer'], 'assignment_id' => ['nullable', 'integer'], 'title' => ['required', 'string', 'max:180'],
            'due_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'instructions' => ['required', 'string', 'max:12000'], 'kind' => ['required', Rule::in(['assignment', 'practical'])],
            'approval_required' => ['sometimes', 'boolean'], 'code_language' => ['nullable', Rule::in(['html', 'css', 'javascript', 'typescript', 'python', 'php', 'sql', 'text'])],
            'starter_code' => ['nullable', 'string', 'max:30000'],
            'skill_ids' => ['sometimes', 'array', 'list', 'max:20'], 'skill_ids.*' => ['required', 'integer', 'distinct', 'exists:skills,id'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->whereIn('status', ['published', 'open'])],
            'rubric' => ['sometimes', 'array', 'list', 'max:12'],
            'rubric.*' => ['array:name,max_score'], 'rubric.*.name' => ['required', 'string', 'max:180', 'distinct'],
            'rubric.*.max_score' => ['required', 'integer', 'between:1,100'],
        ]);
        $this->requireLesson($course, $fields['lesson_id']);
        $values = collect($fields)->except(['assignment_id', 'skill_ids', 'rubric'])->all();
        if (isset($values['due_at'])) {
            $values['due_at'] = str_replace('T', ' ', $values['due_at']).':00';
        }
        $id = $fields['assignment_id'] ?? null;
        $current = $id ? DB::table('assignments')->where('lesson_id', $fields['lesson_id'])->where('id', $id)->lockForUpdate()->first() : null;
        abort_if($id && ! $current, 404);
        if ($current && DB::table('submissions')->where('assignment_id', $id)->exists()) {
            abort_if(array_intersect(['skill_ids', 'rubric', 'code_language', 'starter_code', 'approval_required', 'project_id'], array_keys($fields)),
                409, 'Evaluation settings are locked after a learner starts an assignment.');
        }
        if (array_key_exists('rubric', $fields)) {
            $values['rubric_id'] = null;
            if ($fields['rubric'] !== []) {
                $rubric = $current?->rubric_id ?? $this->add('rubrics', ['title' => $fields['title']]);
                DB::table('rubric_criteria')->where('rubric_id', $rubric)->delete();
                foreach ($fields['rubric'] as $index => $criterion) {
                    $this->add('rubric_criteria', $criterion + ['rubric_id' => $rubric, 'position' => $index + 1]);
                }
                $values['rubric_id'] = $rubric;
            }
        }
        if ($current) {
            DB::table('assignments')->where('id', $id)->update($values + ['updated_at' => now()]);
        } else {
            $id = $this->add('assignments', $values);
        }
        if (array_key_exists('skill_ids', $fields)) {
            DB::table('assignment_skills')->where('assignment_id', $id)->delete();
            foreach ($fields['skill_ids'] as $skill) {
                DB::table('assignment_skills')->insert(['assignment_id' => $id, 'skill_id' => $skill]);
            }
        }
    }

    private function quiz(Request $request, Course $course): void
    {
        $fields = $request->validate([
            'lesson_id' => ['required', 'integer'], 'quiz_id' => ['nullable', 'integer'], 'title' => ['required', 'string', 'max:180'],
            'time_minutes' => ['nullable', 'integer', 'between:1,120'], 'attempt_limit' => ['nullable', 'integer', 'between:1,20'],
            'pass_score' => ['nullable', 'integer', 'between:1,100'],
            'questions' => ['required', 'array', 'list', 'min:1', 'max:30'],
            'questions.*' => ['array:prompt,kind,options,correct,accepted_answers,explanation'],
            'questions.*.prompt' => ['required', 'string', 'max:1500'],
            'questions.*.kind' => ['sometimes', Rule::in(QuizDefinition::KINDS)],
            'questions.*.options' => ['sometimes', 'array', 'list', 'max:6'],
            'questions.*.options.*' => ['required', 'string', 'max:300'],
            'questions.*.correct' => ['sometimes', function ($attribute, $value, $fail): void {
                if ((! is_array($value) && ! is_int($value)) || (is_array($value) && (! array_is_list($value) || count($value) > 6))
                    || collect((array) $value)->contains(fn ($index) => ! is_int($index) || $index < 0 || $index > 5)) {
                    $fail('Select valid answer positions.');
                }
            }],
            'questions.*.accepted_answers' => ['sometimes', 'array', 'list', 'max:10'],
            'questions.*.accepted_answers.*' => ['required', 'string', 'max:300'],
            'questions.*.explanation' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->requireLesson($course, $fields['lesson_id']);
        app(QuizDefinition::class)->save($request, $fields['lesson_id'], $fields);
    }

    private function pricing(Request $request, Course $course, bool $admin): void
    {
        abort_unless($admin, 403);
        $course->forceFill($request->validate([
            'price' => ['required', 'numeric', 'decimal:0,2', 'between:0,999999999999.99'], 'currency' => ['required', Rule::in(['INR', 'USD', 'EUR', 'GBP'])],
            'access_days' => ['nullable', 'integer', 'between:1,36500'], 'certificate_eligible' => ['required', 'boolean'],
        ]))->save();
    }

    private function status(Request $request, Course $course, bool $admin): void
    {
        $target = $request->validate(['status' => ['required', Rule::in(['draft', 'preview', 'published', 'archived'])]])['status'];
        abort_unless($admin || (in_array($course->status, ['draft', 'preview'], true) && in_array($target, ['draft', 'preview'], true)), 403);
        if ($target === 'archived' || ($course->status === 'published' && $target !== 'published')) {
            $request->validate(['confirm' => ['required', 'accepted']]);
        }
        $projection = DB::table('public_courses')->where('slug', $course->slug);
        if ($target === 'published') {
            $category = DB::table('course_categories')->join('categories', 'category_id', '=', 'categories.id')->where('course_id', $course->id)->value('name');
            $modules = $course->modules()->orderBy('position')->pluck('title')->all();
            $outcomes = $course->outcomes ? json_decode($course->outcomes, true) : [];
            $hasLessons = DB::table('lessons')->whereIn('module_id', $course->modules()->select('id'))->exists();
            if (! $category || ! $course->description || ! $outcomes || ! $hasLessons) {
                throw ValidationException::withMessages(['status' => 'Add a category, description, learning outcomes and at least one lesson before publishing.']);
            }
            $old = $projection->first();
            DB::table('public_courses')->upsert([
                'slug' => $course->slug, 'published' => true, 'position' => $old?->position ?? 999,
                'content' => json_encode([
                    'slug' => $course->slug, 'title' => $course->title, 'summary' => $course->summary, 'description' => $course->description,
                    'category' => $category, 'level' => ucfirst($course->difficulty), 'prerequisites' => $course->prerequisites ?: 'No prerequisites listed.',
                    'project' => $course->description, 'outcomes' => $outcomes, 'modules' => $modules,
                    'thumbnail_url' => $course->thumbnail_url, 'duration_minutes' => $course->duration_minutes,
                    'price' => $course->price, 'currency' => $course->currency, 'access_days' => $course->access_days,
                    'certificate_eligible' => $course->certificate_eligible,
                    'featured' => $old ? (bool) (json_decode($old->content, true)['featured'] ?? false) : false,
                ], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
            ], ['slug'], ['content', 'published', 'updated_at']);
        } else {
            $projection->update(['published' => false, 'updated_at' => now()]);
        }
        $course->forceFill(['status' => $target, 'published_at' => $target === 'published' ? ($course->published_at ?? now()) : null])->save();
    }

    public function uploadResource(Request $request, Course $course, AdminAudit $audit): JsonResponse
    {
        Gate::authorize('update', $course);
        $fields = $request->validate([
            'lesson_id' => ['required', 'integer'], 'title' => ['required', 'string', 'max:180'],
            'file' => ['required', 'file', 'mimes:pdf,txt,zip,png,jpg', 'max:20480'],
        ]);
        abort_unless(in_array($course->status, ['draft', 'preview'], true), 409);
        $this->requireLesson($course, $fields['lesson_id']);
        $key = $request->file('file')->store('courses/'.$course->id.'/resources', 'local');
        abort_unless($key, 500);
        try {
            DB::transaction(function () use ($course, $fields, $key, $request, $audit): void {
                $locked = Course::query()->lockForUpdate()->findOrFail($course->id);
                Gate::authorize('update', $locked);
                abort_unless(in_array($locked->status, ['draft', 'preview'], true), 409);
                $this->requireLesson($locked, $fields['lesson_id']);
                $this->saveOrdered('lesson_resources', DB::table('lesson_resources')->where('lesson_id', $fields['lesson_id']), null, [
                    'lesson_id' => $fields['lesson_id'], 'title' => $fields['title'], 'storage_key' => $key,
                ]);
                $audit->record($request->user(), 'course.resource_uploaded', 'course', $course->id);
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($key);
            throw $error;
        }

        return $this->show($course->fresh());
    }

    public function download(Course $course, int $resource): StreamedResponse
    {
        Gate::authorize('update', $course);
        $row = DB::table('lesson_resources')->find($resource);
        abort_unless($row, 404);
        $this->requireLesson($course, $row->lesson_id);
        abort_unless(str_starts_with($row->storage_key, 'courses/'.$course->id.'/resources/') && Storage::disk('local')->exists($row->storage_key), 404);

        return Storage::disk('local')->download($row->storage_key, null, ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function previewVideo(Course $course, int $lesson): StreamedResponse
    {
        Gate::authorize('update', $course);
        $this->requireLesson($course, $lesson);
        $asset = DB::table('video_assets')->where('status', 'ready')->where('delivery', 'local')
            ->find(DB::table('lessons')->where('id', $lesson)->value('video_asset_id'));
        abort_unless($asset && str_starts_with($asset->storage_key, 'course-videos/') && Storage::disk('local')->exists($asset->storage_key), 404);

        return Storage::disk('local')->download($asset->storage_key, null, ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function playback(Course $course, int $lesson, Playback $playback): JsonResponse
    {
        Gate::authorize('update', $course);
        $this->requireLesson($course, $lesson);
        $asset = DB::table('video_assets')->find(DB::table('lessons')->where('id', $lesson)->value('video_asset_id'));
        abort_unless($asset, 404);

        return $this->result($playback->source($asset, url('/api/v1/editor/courses/'.$course->id.'/lessons/'.$lesson.'/video')));
    }

    private function requireModule(Course $course, int $module): void
    {
        abort_unless($course->modules()->whereKey($module)->exists(), 404);
    }

    private function requireLesson(Course $course, int $lesson): void
    {
        abort_unless(DB::table('lessons')->where('id', $lesson)->whereIn('module_id', $course->modules()->select('id'))->exists(), 404);
    }

    private function syncSingle(string $table, int $course, string $key, ?int $value): void
    {
        DB::table($table)->where('course_id', $course)->delete();
        if ($value) {
            $this->add($table, ['course_id' => $course, $key => $value]);
        }
    }

    private function saveOrdered(string $table, $query, ?int $id, array $data): void
    {
        if ($id) {
            $query->where('id', $id);
            abort_unless($query->exists(), 404);
            $query->update($data + ['updated_at' => now()]);
        } else {
            $this->add($table, $data + ['position' => ($query->max('position') ?? 0) + 1]);
        }
    }

    private function add(string $table, array $data): int
    {
        return DB::table($table)->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
    }

    private function result(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status)->header('Cache-Control', 'no-store');
    }
}
