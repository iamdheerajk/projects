<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Events\AutomationOccurred;
use App\Services\EntitlementLedger;
use App\Services\Payments\Razorpay;
use App\Services\StudentLearning;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CatalogueController
{
    public function __construct(private StudentLearning $learning) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'category' => ['nullable', 'string', 'max:100'],
            'difficulty' => ['nullable', Rule::in(['beginner', 'intermediate', 'advanced'])],
            'price' => ['nullable', Rule::in(['free', 'paid'])],
            'sort' => ['nullable', Rule::in(['recent', 'title', 'duration'])], 'page' => ['nullable', 'integer', 'between:1,10000'],
        ]);
        $query = $this->learning->cards();
        if ($filters['q'] ?? null) {
            $query->where(fn ($q) => $q->whereLike('courses.title', '%'.$filters['q'].'%')->orWhereLike('courses.summary', '%'.$filters['q'].'%'));
        }
        if ($filters['category'] ?? null) {
            $query->whereIn('courses.id', DB::table('course_categories')->join('categories', 'categories.id', '=', 'course_categories.category_id')
                ->where('categories.slug', $filters['category'])->select('course_id'));
        }
        if ($filters['difficulty'] ?? null) {
            $query->where('courses.difficulty', $filters['difficulty']);
        }
        match ($filters['price'] ?? null) {
            'free' => $query->where('courses.price', 0),
            'paid' => $query->where('courses.price', '>', 0),
            default => null,
        };
        match ($filters['sort'] ?? 'recent') {
            'title' => $query->orderBy('courses.title'),
            'duration' => $query->orderByRaw('courses.duration_minutes IS NULL')->orderBy('courses.duration_minutes'),
            default => $query->orderByDesc('courses.published_at'),
        };

        return $this->result([
            'courses' => $query->orderByDesc('courses.id')->paginate(12),
            'categories' => DB::table('categories')->whereIn('id', DB::table('course_categories')->whereIn('course_id', $this->learning->published()->select('id'))
                ->select('category_id'))->orderBy('name')->get(['name', 'slug']),
            'recommended' => $this->learning->recommendations($request->user()),
        ]);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $course = $this->learning->published()->where('courses.slug', $slug)->first();
        abort_unless($course, 404);
        $user = $request->user();
        $access = $this->learning->access($user->id, $course->id);
        $enrollment = $this->learning->enrollment($user->id, $course->id);
        $progress = $this->learning->progress($enrollment, $course->id);
        $course->outcomes = json_decode($course->outcomes ?? '[]', true);
        $lessons = $this->learning->lessons($course->id)->get(['lessons.id', 'lessons.title', 'lessons.module_id', 'lessons.video_asset_id']);
        $modules = DB::table('modules')->where('course_id', $course->id)->orderBy('position')->get(['id', 'title']);
        foreach ($modules as $module) {
            $module->lessons = $lessons->where('module_id', $module->id)->map(fn ($lesson) => [
                'id' => $lesson->id, 'title' => $lesson->title, 'kind' => $lesson->video_asset_id ? 'video' : 'text',
            ])->values();
        }
        $action = match (true) {
            $lessons->isEmpty() => 'unavailable',
            ! $access && (float) $course->price > 0 => 'purchase',
            ! $access && DB::table('course_entitlements')->where('user_id', $user->id)->where('course_id', $course->id)->exists() => 'unavailable',
            ! $access || ! $enrollment => 'enroll',
            $enrollment->status === 'completed' => 'completed',
            $progress['started'] => 'continue',
            default => 'start',
        };

        return $this->result([
            'course' => $course, 'modules' => $modules, 'action' => $action, 'progress' => $progress,
            'has_access' => $access !== null && $enrollment !== null, 'expires_at' => $access?->expires_at,
            'checkout_available' => app(Razorpay::class)->allows($course->currency),
            'instructors' => DB::table('course_instructors')->join('users', 'users.id', '=', 'course_instructors.instructor_id')
                ->where('course_id', $course->id)->whereNull('users.suspended_at')->get(['users.name']),
            'skills' => DB::table('course_skills')->join('skills', 'skills.id', '=', 'course_skills.skill_id')->where('course_id', $course->id)->pluck('skills.name'),
            'practical' => DB::table('assignments')->whereIn('lesson_id', $lessons->pluck('id'))->orderBy('id')->get(['title', 'kind', 'due_at']),
            'quizzes' => DB::table('quizzes')->whereIn('lesson_id', $lessons->pluck('id'))->orderBy('id')->pluck('title'),
        ]);
    }

    public function enroll(Request $request, string $slug, EntitlementLedger $ledger): JsonResponse
    {
        $user = $request->user();
        DB::transaction(function () use ($user, $slug, $ledger): void {
            $course = $this->learning->published()->where('slug', $slug)->lockForUpdate()->first();
            abort_unless($course && $this->learning->lessons($course->id)->exists(), 404);
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $access = $this->learning->access($user->id, $course->id);
            if (! $access) {
                abort_if((float) $course->price > 0 || DB::table('course_entitlements')->where('user_id', $user->id)->where('course_id', $course->id)->exists(), 403);
                $ledger->change($user->id, $course->id, 'granted', 'free-enrollment:'.$user->id.':'.$course->id,
                    'Free self-enrollment', $user->id, $course->access_days ? now()->addDays($course->access_days) : null);
            }
            $existing = DB::table('enrollments')->where('user_id', $user->id)->where('course_id', $course->id)->first();
            abort_if($existing && ! in_array($existing->status, ['active', 'completed'], true), 409);
            if (! $existing) {
                DB::table('enrollments')->insert(['course_id' => $course->id, 'user_id' => $user->id, 'status' => 'active',
                    'enrolled_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                event(new AutomationOccurred('course.enrolled', "{$user->id}:{$course->id}", $user->id, ['course_id' => $course->id]));
            }
        }, attempts: 3);

        return $this->show($request, $slug);
    }

    public function purchaseInterest(Request $request, string $slug): JsonResponse
    {
        $course = $this->learning->published()->where('slug', $slug)->where('price', '>', 0)->first();
        abort_unless($course, 404);
        $user = $request->user();
        DB::transaction(function () use ($user, $course): void {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $exists = DB::table('public_enquiries')->where('email', $user->email)->where('course_slug', $course->slug)
                ->where('kind', 'course')->exists();
            if (! $exists) {
                DB::table('public_enquiries')->insert(['kind' => 'course', 'name' => $user->name, 'email' => Str::lower($user->email),
                    'course_slug' => $course->slug, 'attribution' => '{}', 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        return $this->result(['received' => true], 202);
    }

    private function result(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status)->header('Cache-Control', 'no-store');
    }
}
