<?php

namespace App\Http\Controllers\Api\V1\Projects;

use App\Models\User;
use App\Services\AdminAudit;
use App\Services\Projects\ProjectHub;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class ProjectController
{
    public function __construct(private ProjectHub $hub, private AdminAudit $audit) {}

    public function marketplace(Request $request): JsonResponse
    {
        $this->student($request->user());
        $fields = $request->validate([
            'q' => ['nullable', 'string', 'max:120'], 'category' => ['nullable', Rule::in(ProjectHub::CATEGORIES)],
            'compensation' => ['nullable', 'in:paid,unpaid'], 'skill' => ['nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'between:1,10000'],
        ]);
        $projects = $this->cards()->whereIn('status', ProjectHub::OPEN)->where('applications_close_at', '>', now());
        if (filled($fields['q'] ?? null)) {
            $query = trim($fields['q']);
            $projects->where(fn ($q) => $q->whereLike('title', '%'.$query.'%')->orWhereLike('description', '%'.$query.'%'));
        }
        if ($category = $fields['category'] ?? null) {
            $projects->where('category', $category);
        }
        if (($fields['compensation'] ?? null) === 'paid') {
            $projects->whereNotNull('currency');
        } elseif (($fields['compensation'] ?? null) === 'unpaid') {
            $projects->whereNull('currency');
        }
        if ($skill = $fields['skill'] ?? null) {
            $projects->whereIn('projects.id', DB::table('project_skills')->where('skill_id', $skill)->select('project_id'));
        }
        $student = $request->user()->id;

        return $this->result([
            'projects' => $projects->orderBy('applications_close_at')->orderByDesc('id')->paginate(12)->through(function ($project) use ($student) {
                $matches = $this->hub->matches($project->id, $student);

                return (array) $project + [
                    'eligible' => $this->hub->eligible($matches),
                    'verified' => collect($matches)->where('level', 'verified')->count(),
                    'assessed' => collect($matches)->where('level', 'assessed')->count(),
                ];
            }),
            'skills' => $this->skills(),
            'has_legacy_projects' => DB::table('projects')->where('hub_enabled', false)->whereIn('status', ProjectHub::OPEN)->exists(),
        ]);
    }

    public function mine(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->student($user);
        $request->validate(['page' => ['sometimes', 'integer', 'between:1,10000']]);
        $applications = DB::table('project_applications')->join('projects', 'projects.id', '=', 'project_applications.project_id')
            ->where('projects.hub_enabled', true)->where('project_applications.user_id', $user->id)->latest('project_applications.id')
            ->paginate(12, ['project_applications.id', 'project_applications.status', 'projects.id as project_id', 'projects.title', 'project_applications.created_at']);
        $portfolio = DB::table('project_portfolio_evidence')->join('portfolio_items', 'portfolio_items.id', '=', 'project_portfolio_evidence.portfolio_item_id')
            ->join('portfolios', 'portfolios.id', '=', 'portfolio_items.portfolio_id')->where('portfolios.user_id', $user->id)
            ->latest('project_portfolio_evidence.id')->limit(50)->get(['portfolio_items.id', 'portfolio_items.title', 'portfolio_items.description', 'portfolios.visibility']);

        return $this->result(compact('applications', 'portfolio'));
    }

    public function show(Request $request, int $project): JsonResponse
    {
        $user = $request->user();
        $entry = $this->hub->project($project);
        $manage = $this->hub->manage($user, $entry);
        $application = DB::table('project_applications')->where('project_id', $project)->where('user_id', $user->id)
            ->first(['id', 'status', 'portfolio_url', 'terms_accepted_at']);
        abort_unless($manage || ($user->can('onboarding.manage-own') && (in_array($entry->status, ProjectHub::OPEN, true) || $application)), 404);
        $matches = $this->hub->matches($project, $user->id);

        $workspace = $manage || $this->hub->members($project)->where('project_members.user_id', $user->id)->exists();
        if (! $workspace) {
            $entry->repository_url = null;
        }

        return $this->result(array_diff_key((array) $entry, ['owner_id' => true, 'hub_enabled' => true]) + [
            'manage' => $manage, 'application' => $application, 'matches' => $matches,
            'can_apply' => (int) $entry->owner_id !== $user->id && ! $application && $this->hub->applicationOpen($entry) && $this->hub->eligible($matches) && $user->can('onboarding.manage-own'),
            'applications_open' => $this->hub->applicationOpen($entry),
            'milestones' => $this->hub->milestones($project)->orderBy('due_at')->orderBy('id')->get(),
            'has_workspace' => $workspace,
        ]);
    }

    public function apply(Request $request, int $project): JsonResponse
    {
        $student = $request->user();
        $this->student($student);
        $fields = $request->validate([
            'cover_note' => ['required', 'string', 'max:3000'], 'portfolio_url' => ['nullable', 'url:https', 'max:500'],
            'accept_terms' => ['accepted'],
        ]);
        $id = DB::transaction(function () use ($project, $student, $fields): int {
            $entry = $this->hub->project($project, true);
            abort_if((int) $entry->owner_id === $student->id, 403);
            $previous = DB::table('project_applications')->where('project_id', $project)->where('user_id', $student->id)->first();
            if ($previous) {
                abort_unless($previous->cover_note === $fields['cover_note'] && $previous->portfolio_url === ($fields['portfolio_url'] ?? null), 409);

                return $previous->id;
            }
            abort_unless($this->hub->applicationOpen($entry), 409, 'Applications are closed.');
            $matches = $this->hub->matches($project, $student->id);
            abort_unless($this->hub->eligible($matches), 403, 'This project requires verified skill evidence.');
            $id = DB::table('project_applications')->insertGetId([
                'project_id' => $project, 'user_id' => $student->id, 'status' => 'submitted',
                'cover_note' => $fields['cover_note'], 'portfolio_url' => $fields['portfolio_url'] ?? null,
                'skill_match' => json_encode($matches, JSON_THROW_ON_ERROR), 'terms_accepted_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record($student, 'projects.application_submitted', 'project_application', $id);

            return $id;
        }, attempts: 3);

        return $this->result(['id' => $id]);
    }

    public function manageIndex(Request $request): JsonResponse
    {
        $manager = $request->user();
        $this->manager($manager);
        $request->validate(['page' => ['sometimes', 'integer', 'between:1,10000']]);
        $rows = $this->cards()->when(! $manager->can('portal.admin'), fn ($q) => $q->where('owner_id', $manager->id))
            ->latest('id')->paginate(15);

        return $this->result(['projects' => $rows, 'skills' => $this->skills()]);
    }

    public function save(Request $request, ?int $project = null): JsonResponse
    {
        $manager = $request->user();
        $this->manager($manager);
        if ($project !== null) {
            abort_unless($this->hub->manage($manager, $this->hub->project($project)), 404);
        }
        $fields = $request->validate([
            'title' => ['required', 'string', 'max:160'], 'description' => ['required', 'string', 'max:5000'],
            'category' => ['required', Rule::in(ProjectHub::CATEGORIES)],
            'requirements' => ['required', 'string', 'max:5000'], 'terms' => ['required', 'string', 'max:8000'],
            'applications_close_at' => ['required', 'date', 'after:now'], 'due_at' => ['required', 'date', 'after:applications_close_at'],
            'currency' => ['required_if:category,paid', 'nullable', 'in:INR,USD,EUR,GBP'],
            'repository_url' => ['nullable', 'url:https', 'max:500', self::githubRule()],
            'skills' => ['present', 'array', 'list', 'max:30'],
            'skills.*' => ['required', 'array:id,required'], 'skills.*.id' => ['required', 'distinct', 'integer', 'exists:skills,id'],
            'skills.*.required' => ['required', 'boolean'],
            'milestones' => ['present', 'array', 'list', 'max:20'], 'milestones.*' => ['required', 'array:title,criteria,due_at,amount_minor'],
            'milestones.*.title' => ['required', 'string', 'max:160'], 'milestones.*.criteria' => ['required', 'string', 'max:3000'],
            'milestones.*.due_at' => ['required', 'date', 'after_or_equal:applications_close_at', 'before_or_equal:due_at'],
            'milestones.*.amount_minor' => ['required', 'integer', 'between:0,100000000'],
        ]);
        $currency = $fields['currency'] ?? null;
        abort_if(! $currency && collect($fields['milestones'])->sum('amount_minor') > 0, 422, 'Choose a currency for paid milestones.');
        $id = DB::transaction(function () use ($manager, $project, $fields, $currency): int {
            $values = array_diff_key($fields, array_flip(['skills', 'milestones']));
            $values['applications_close_at'] = Carbon::parse($fields['applications_close_at'])->utc();
            $values['due_at'] = Carbon::parse($fields['due_at'])->utc();
            $values += ['currency' => $currency, 'repository_url' => null];
            $values['updated_at'] = now();
            if ($project !== null) {
                $entry = $this->hub->project($project, true);
                abort_unless($this->hub->manage($manager, $entry), 404);
                abort_unless($entry->status === 'draft', 409, 'Published terms are locked.');
                DB::table('projects')->where('id', $project)->update($values);
                $this->hub->milestones($project)->delete();
                DB::table('project_skills')->where('project_id', $project)->delete();
            } else {
                $project = DB::table('projects')->insertGetId($values + ['owner_id' => $manager->id, 'status' => 'draft', 'hub_enabled' => true,
                    'slug' => Str::slug(Str::limit($fields['title'], 110, '')).'-'.Str::lower(Str::random(12)), 'created_at' => now()]);
            }
            foreach ($fields['milestones'] as $milestone) {
                $milestone['due_at'] = Carbon::parse($milestone['due_at'])->utc();
                DB::table('project_milestones')->insert($milestone + ['project_id' => $project, 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach ($fields['skills'] as $skill) {
                DB::table('project_skills')->insert(['project_id' => $project, 'skill_id' => $skill['id'], 'requires_verified' => $skill['required'],
                    'created_at' => now(), 'updated_at' => now()]);
            }
            $this->audit->record($manager, 'projects.draft_saved', 'project', $project);

            return $project;
        }, attempts: 3);

        return $this->result(['id' => $id]);
    }

    public static function githubRule(): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail): void {
            if (! is_string($value) || ! preg_match('~^https://github\.com/[a-zA-Z0-9-]+/[a-zA-Z0-9_.-]+/?$~D', $value)) {
                $fail('Use an HTTPS GitHub repository link.');
            }
        };
    }

    private function cards(): Builder
    {
        return DB::table('projects')->where('hub_enabled', true)
            ->select(['id', 'title', 'description', 'category', 'currency', 'status', 'applications_close_at', 'due_at'])
            ->addSelect(['amount_minor' => DB::table('project_milestones')->whereColumn('project_id', 'projects.id')->selectRaw('COALESCE(SUM(amount_minor), 0)')]);
    }

    private function skills()
    {
        return DB::table('skills')->orderBy('name')->get(['id', 'name']);
    }

    private function student(User $user): void
    {
        abort_unless($user->can('onboarding.manage-own'), 403);
    }

    private function manager(User $user): void
    {
        abort_unless($user->can('portal.admin') || $user->can('portal.projects'), 403);
    }

    private function result(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
