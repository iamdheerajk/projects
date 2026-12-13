<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Events\AutomationOccurred;
use App\Models\User;
use App\Services\Assessment\AssignmentEvidence;
use App\Services\Career\Library;
use App\Services\Engagement\Engagement;
use App\Services\LessonCompletion;
use App\Services\StudentLearning;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WorkspaceController
{
    public function __construct(private StudentLearning $learning) {}

    public function dashboard(Request $request, Engagement $engagement): JsonResponse
    {
        $user = $request->user();
        $report = $engagement->report($user);
        $entries = $this->learning->activeEnrollments($user->id)
            ->orderByDesc('enrollments.updated_at')->orderByDesc('enrollments.id')->limit(5)
            ->get(['enrollments.id', 'enrollments.status', 'enrollments.course_id', 'courses.slug', 'courses.title', 'courses.summary']);
        $next = $entries->map(fn ($entry) => $this->learning->libraryEntry($user->id, $entry))->first(fn ($entry) => $entry['progress']['resume_lesson_id']);
        $week = array_slice($report['calendar'], -7);
        $activity = [
            'week' => array_map(fn ($day) => ['date' => $day['date'], 'label' => $day['label'], 'value' => $day['minutes']], $week),
            'today_minutes' => $week[6]['minutes'], 'streak' => $report['streak']['current'], 'timezone' => $report['timezone'],
        ];
        $upcoming = $this->assignmentRows($user)->whereNotNull('assignments.due_at')->where('assignments.due_at', '>=', now())
            ->whereNotExists(fn ($q) => $q->from('submissions')->whereColumn('submissions.assignment_id', 'assignments.id')
                ->whereColumn('submissions.enrollment_id', 'enrollments.id'))->orderBy('assignments.due_at')->limit(5)->get();

        return $this->result([
            'name' => $user->profile?->display_name ?: $user->name,
            'next' => $next, 'activity' => $activity,
            'learning_totals' => DB::table('enrollments')->where('user_id', $user->id)->whereIn('status', ['active', 'completed'])
                ->selectRaw('COUNT(*) AS enrolled, COUNT(CASE WHEN status = ? THEN 1 END) AS completed', ['completed'])->first(),
            'mission' => $report['mission'],
            'engagement' => ['xp' => $report['xp'], 'weekly' => $report['weekly'], 'badges' => $report['badges']->take(4)],
            'daily_goal_minutes' => $report['settings']['has_daily_goal'] ? $report['settings']['daily_minutes'] : null,
            'deadlines' => $upcoming, 'recommended' => $this->learning->recommendations($user),
            'skills' => $this->skillsRows($user)->limit(4)->get(),
            'projects' => $this->projects()->limit(3)->get(),
            'career' => $this->career($user)->limit(3)->get(),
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
                ->leftJoin('submissions', fn ($join) => AssignmentEvidence::latest($join, 'enrollments.id'))
                ->addSelect('submissions.status as submission_status', 'submissions.id as submission_id')
                ->addSelect([
                    'score' => DB::table('submission_reviews')->whereColumn('submission_id', 'submissions.id')->orderByDesc('updated_at')->orderByDesc('id')->limit(1)->select('score'),
                    'feedback' => DB::table('submission_reviews')->whereColumn('submission_id', 'submissions.id')->orderByDesc('updated_at')->orderByDesc('id')->limit(1)->select('feedback'),
                ])
                ->orderByRaw('assignments.due_at IS NULL')->orderBy('assignments.due_at')->orderBy('assignments.id'),
            'skills' => $this->skillsRows($user),
            'projects' => $this->projects()->when($request->boolean('legacy'), fn ($query) => $query->where('hub_enabled', false)),
            'career' => $this->careerPanel($user),
            'certificates' => DB::table('certificates')->join('courses', 'courses.id', '=', 'certificates.course_id')
                ->where('certificates.user_id', $user->id)->whereNull('certificates.revoked_at')->orderByDesc('certificates.issued_at')
                ->select('certificates.id', 'certificates.serial', 'certificates.issued_at', 'courses.title'),
            'notifications' => DB::table('notifications')->where('user_id', $user->id)->orderByDesc('id')->select('id', 'type', 'title', 'body', 'created_at', 'read_at'),
            default => abort(404),
        };

        return $this->result(['entries' => $work->paginate(12)]);
    }

    public function submit(Request $request, int $assignment, LessonCompletion $completion): JsonResponse
    {
        $input = $request->validate(['response' => ['required', 'string', 'max:6000']]);
        $user = $request->user();

        return DB::transaction(function () use ($user, $assignment, $input, $completion): JsonResponse {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $row = $this->assignmentRows($user)->where('assignments.id', $assignment)->first();
            abort_unless($row, 404);
            $definition = DB::table('assignments')->find($assignment);
            abort_if($definition->code_language || $definition->approval_required || $definition->rubric_id, 409, 'Open the assignment workspace to submit.');
            $existing = DB::table('submissions')->where('assignment_id', $assignment)->where('enrollment_id', $row->enrollment_id)->where('attempt_number', 1)->first();
            if ($existing) {
                abort_unless($existing->response === $input['response'] && $existing->submitted_at, 409);

                return $this->result(['submitted' => true]);
            }
            abort_if($row->due_at && Carbon::parse($row->due_at)->isPast(), 409);
            $submission = DB::table('submissions')->insertGetId([
                'assignment_id' => $assignment, 'enrollment_id' => $row->enrollment_id, 'attempt_number' => 1,
                'status' => 'submitted', 'response' => $input['response'], 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            event(new AutomationOccurred('assignment.submitted', (string) $submission, $user->id, ['assignment_id' => $assignment, 'submission_id' => $submission]));
            [$lesson, $enrollment] = $this->learning->requireLesson($user, $row->lesson_id);

            return $this->result(['submitted' => true] + $completion->reconcile($lesson, $enrollment));
        }, attempts: 3);
    }

    public function readNotification(Request $request, int $notification): JsonResponse
    {
        $query = DB::table('notifications')->where('user_id', $request->user()->id)->where('id', $notification);
        abort_unless($query->exists(), 404);
        $query->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        return $this->result(['read' => true]);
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
                'enrollments.id as enrollment_id', 'courses.title as course_title', 'courses.slug', 'assignments.lesson_id');
    }

    private function projects()
    {
        return DB::table('projects')->whereIn('status', ['published', 'open'])->orderByDesc('id')->select('id', 'title', 'description');
    }

    private function career(User $user)
    {
        return app(Library::class)->visible('content', $user)->orderByDesc('id')->select('id', 'title', 'slug');
    }

    private function careerPanel(User $user)
    {
        $content = app(Library::class)->visible('content', $user)
            ->selectRaw("id, title, body, 'article' as kind, updated_at");
        $internships = app(Library::class)->visible('opportunities', $user)->join('internships', 'internships.opportunity_id', '=', 'opportunities.id')
            ->where('opportunities.status', 'published')->where(fn ($q) => $q->whereNull('deadline')->orWhere('deadline', '>', now()))
            ->selectRaw("internships.id, opportunities.title, opportunities.description as body, 'internship' as kind, opportunities.updated_at");

        return DB::query()->fromSub($content->unionAll($internships), 'career_updates')->orderByDesc('updated_at')->orderByDesc('id')->orderBy('kind');
    }

    private function skillsRows(User $user)
    {
        return DB::table('skill_evidence')->join('skills', 'skills.id', '=', 'skill_evidence.skill_id')
            ->where('user_id', $user->id)->orderByDesc('skill_evidence.id')->select('skill_evidence.id', 'skills.name as title', 'skill_evidence.title as description', 'skill_evidence.level', 'skill_evidence.verified_at');
    }

    private function result(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
