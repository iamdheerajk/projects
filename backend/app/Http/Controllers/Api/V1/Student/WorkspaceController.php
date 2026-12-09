<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Models\User;
use App\Services\StudentLearning;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class WorkspaceController
{
    public function __construct(private StudentLearning $learning) {}

    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $activity = $this->activity($user);
        $entries = DB::table('enrollments')->join('courses', 'courses.id', '=', 'enrollments.course_id')
            ->where('enrollments.user_id', $user->id)->where('enrollments.status', 'active')
            ->whereIn('courses.id', DB::table('course_entitlements')->where('user_id', $user->id)->where('status', 'granted')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->select('course_id'))
            ->where('courses.status', 'published')->where('courses.published_at', '<=', now())
            ->orderByDesc('enrollments.updated_at')->orderByDesc('enrollments.id')->limit(5)
            ->get(['enrollments.id', 'enrollments.status', 'enrollments.course_id', 'courses.slug', 'courses.title', 'courses.summary']);
        $next = $entries->map(fn ($entry) => $this->learning->libraryEntry($user->id, $entry))->first(fn ($entry) => $entry['progress']['resume_lesson_id']);
        $today = now($user->profile?->timezone ?? 'UTC')->startOfDay()->utc();
        $lessonDone = DB::table('lesson_progress')->join('enrollments', 'enrollments.id', '=', 'lesson_progress.enrollment_id')
            ->where('enrollments.user_id', $user->id)->where('completed_at', '>=', $today)->exists();
        $upcoming = $this->assignmentRows($user)->whereNotNull('assignments.due_at')->where('assignments.due_at', '>=', now())
            ->whereNotExists(fn ($q) => $q->from('submissions')->whereColumn('submissions.assignment_id', 'assignments.id')
                ->whereColumn('submissions.enrollment_id', 'enrollments.id'))->orderBy('assignments.due_at')->limit(5)->get();

        return $this->result([
            'name' => $user->profile?->display_name ?: $user->name,
            'next' => $next, 'activity' => $activity,
            'learning_totals' => DB::table('enrollments')->where('user_id', $user->id)->whereIn('status', ['active', 'completed'])
                ->selectRaw('COUNT(*) AS enrolled, COUNT(CASE WHEN status = ? THEN 1 END) AS completed', ['completed'])->first(),
            'mission' => ['title' => 'Complete a lesson today', 'done' => $lessonDone],
            'daily_goal_minutes' => DB::table('student_onboarding')->where('user_id', $user->id)->value('daily_minutes'),
            'deadlines' => $upcoming, 'recommended' => $this->learning->recommendations($user),
            'skills' => $this->skillsRows($user)->limit(4)->get(),
            'projects' => $this->projects()->limit(3)->get(),
            'career' => $this->career()->limit(3)->get(),
            'achievements' => DB::table('user_achievements')->join('achievements', 'achievements.id', '=', 'user_achievements.achievement_id')
                ->where('user_id', $user->id)->orderByDesc('achieved_at')->limit(4)->get(['title', 'description', 'achieved_at']),
        ]);
    }

    public function panel(Request $request, string $panel): JsonResponse
    {
        $request->validate(['page' => ['nullable', 'integer', 'between:1,10000']]);
        $user = $request->user();
        $work = match ($panel) {
            'assignments' => $this->assignmentRows($user)
                ->leftJoin('submissions', fn ($join) => $join->on('submissions.assignment_id', '=', 'assignments.id')->on('submissions.enrollment_id', '=', 'enrollments.id')->where('submissions.attempt_number', 1))
                ->addSelect('submissions.status as submission_status', 'submissions.id as submission_id')
                ->addSelect([
                    'score' => DB::table('submission_reviews')->whereColumn('submission_id', 'submissions.id')->orderByDesc('updated_at')->orderByDesc('id')->limit(1)->select('score'),
                    'feedback' => DB::table('submission_reviews')->whereColumn('submission_id', 'submissions.id')->orderByDesc('updated_at')->orderByDesc('id')->limit(1)->select('feedback'),
                ])
                ->orderByRaw('assignments.due_at IS NULL')->orderBy('assignments.due_at')->orderBy('assignments.id'),
            'skills' => $this->skillsRows($user),
            'projects' => $this->projects(),
            'career' => $this->career()->addSelect('body'),
            'certificates' => DB::table('certificates')->join('courses', 'courses.id', '=', 'certificates.course_id')
                ->where('certificates.user_id', $user->id)->whereNull('certificates.revoked_at')->orderByDesc('certificates.issued_at')
                ->select('certificates.id', 'certificates.serial', 'certificates.issued_at', 'courses.title'),
            'notifications' => DB::table('notifications')->where('user_id', $user->id)->orderByDesc('id')->select('id', 'title', 'body', 'created_at', 'read_at'),
            default => abort(404),
        };

        return $this->result(['entries' => $work->paginate(12)]);
    }

    public function submit(Request $request, int $assignment): JsonResponse
    {
        $input = $request->validate(['response' => ['required', 'string', 'max:6000']]);
        $user = $request->user();

        return DB::transaction(function () use ($user, $assignment, $input): JsonResponse {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $row = $this->assignmentRows($user)->where('assignments.id', $assignment)->first();
            abort_unless($row, 404);
            $existing = DB::table('submissions')->where('assignment_id', $assignment)->where('enrollment_id', $row->enrollment_id)->where('attempt_number', 1)->first();
            if ($existing) {
                abort_unless($existing->response === $input['response'], 409);

                return $this->result(['submitted' => true]);
            }
            abort_if($row->due_at && Carbon::parse($row->due_at)->isPast(), 409);
            DB::table('submissions')->insert([
                'assignment_id' => $assignment, 'enrollment_id' => $row->enrollment_id, 'attempt_number' => 1,
                'status' => 'submitted', 'response' => $input['response'], 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $this->result(['submitted' => true]);
        }, attempts: 3);
    }

    public function readNotification(Request $request, int $notification): JsonResponse
    {
        $query = DB::table('notifications')->where('user_id', $request->user()->id)->where('id', $notification);
        abort_unless($query->exists(), 404);
        $query->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        return $this->result(['read' => true]);
    }

    public function focus(Request $request): JsonResponse
    {
        $row = DB::table('focus_sessions')->where('user_id', $request->user()->id)->whereNull('ended_at')
            ->where('started_at', '>', now()->subHours(2))->orderByDesc('id')->first();

        return $this->result(['started_at' => $row ? Carbon::parse($row->started_at)->toISOString() : null]);
    }

    public function focusChange(Request $request): JsonResponse
    {
        $action = $request->validate(['action' => ['required', 'in:start,stop']])['action'];
        $user = $request->user();
        DB::transaction(function () use ($user, $action): void {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $query = DB::table('focus_sessions')->where('user_id', $user->id)->whereNull('ended_at');
            $query->where('started_at', '<=', now()->subHours(2))->update(['ended_at' => DB::raw('started_at'), 'updated_at' => now()]);
            $active = DB::table('focus_sessions')->where('user_id', $user->id)->whereNull('ended_at');
            if ($action === 'stop') {
                $active->update(['ended_at' => now(), 'updated_at' => now()]);
            } elseif (! $active->exists()) {
                DB::table('focus_sessions')->insert(['user_id' => $user->id, 'started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        return $this->focus($request);
    }

    private function assignmentRows(User $user)
    {
        return DB::table('assignments')->join('lessons', 'lessons.id', '=', 'assignments.lesson_id')
            ->join('modules', 'modules.id', '=', 'lessons.module_id')->join('courses', 'courses.id', '=', 'modules.course_id')
            ->join('enrollments', 'enrollments.course_id', '=', 'courses.id')->where('enrollments.user_id', $user->id)
            ->whereIn('enrollments.status', ['active', 'completed'])->where('courses.status', 'published')->where('courses.published_at', '<=', now())
            ->whereIn('courses.id', DB::table('course_entitlements')->where('user_id', $user->id)->where('status', 'granted')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->select('course_id'))
            ->select('assignments.id', 'assignments.title', 'assignments.kind', 'assignments.instructions', 'assignments.due_at',
                'enrollments.id as enrollment_id', 'courses.title as course_title', 'courses.slug');
    }

    private function projects()
    {
        return DB::table('projects')->whereIn('status', ['published', 'open'])->orderByDesc('id')->select('id', 'title', 'description');
    }

    private function career()
    {
        return DB::table('career_content')->where('status', 'published')->orderByDesc('id')->select('id', 'title', 'slug');
    }

    private function skillsRows(User $user)
    {
        return DB::table('skill_evidence')->join('skills', 'skills.id', '=', 'skill_evidence.skill_id')
            ->where('user_id', $user->id)->orderByDesc('skill_evidence.id')->select('skill_evidence.id', 'skills.name as title', 'skill_evidence.title as description');
    }

    private function activity(User $user): array
    {
        $timezone = $user->profile?->timezone ?? 'UTC';
        $today = now($timezone)->startOfDay();
        $sessions = DB::table('learning_sessions')->join('enrollments', 'enrollments.id', '=', 'learning_sessions.enrollment_id')
            ->where('enrollments.user_id', $user->id)->whereColumn('ended_at', '>', 'started_at')
            ->where('ended_at', '>=', $today->copy()->subDays(365)->utc())->orderBy('started_at')->get(['started_at', 'ended_at']);
        $days = [];
        $last = 0;
        foreach ($sessions as $session) {
            $start = max(Carbon::parse($session->started_at)->timestamp, $last);
            $end = Carbon::parse($session->ended_at)->timestamp;
            $last = max($end, $last);
            for ($cursor = $start; $cursor < $end;) {
                $local = Carbon::createFromTimestamp($cursor, $timezone);
                $boundary = min($end, $local->copy()->startOfDay()->addDay()->timestamp);
                $date = $local->toDateString();
                $days[$date] = ($days[$date] ?? 0) + ($boundary - $cursor);
                $cursor = $boundary;
            }
        }
        $streak = 0;
        $cursor = $today->copy();
        if (empty($days[$cursor->toDateString()])) {
            $cursor->subDay();
        }
        while (! empty($days[$cursor->toDateString()])) {
            $streak++;
            $cursor->subDay();
        }
        $week = [];
        for ($offset = 6; $offset >= 0; $offset--) {
            $date = $today->copy()->subDays($offset);
            $week[] = ['date' => $date->toDateString(), 'label' => $date->format('D'), 'value' => intdiv($days[$date->toDateString()] ?? 0, 60)];
        }

        return ['week' => $week, 'today_minutes' => $week[6]['value'], 'streak' => $streak, 'timezone' => $timezone];
    }

    private function result(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
