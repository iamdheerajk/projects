<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\User;
use App\Services\AccessControl;
use App\Services\AdminAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminController
{
    public function dashboard(): JsonResponse
    {
        $since = now()->subDays(30);
        $students = User::query()->whereExists(fn ($q) => $q->from('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->whereColumn('user_roles.user_id', 'users.id')->where('roles.slug', 'student')
            ->where(fn ($valid) => $valid->whereNull('expires_at')->orWhere('expires_at', '>', now())));
        $active = (clone $students)->whereNull('suspended_at')->where(function ($q) use ($since): void {
            $q->whereExists(fn ($audit) => $audit->from('audit_logs')->whereColumn('actor_id', 'users.id')
                ->where('action', 'auth.login')->where('created_at', '>=', $since))
                ->orWhereExists(fn ($learn) => $learn->from('learning_sessions')->join('enrollments', 'enrollments.id', '=', 'learning_sessions.enrollment_id')
                    ->whereColumn('enrollments.user_id', 'users.id')->where('learning_sessions.started_at', '>=', $since));
        })->count();
        $total = $students->count();
        $enrolled = DB::table('enrollments')->count();
        $completed = DB::table('enrollments')->where('status', 'completed')->count();
        $funds = DB::table('payments')->join('orders', 'orders.id', '=', 'payments.order_id')->where('payments.status', 'captured')
            ->selectRaw('orders.currency, payments.amount as value')
            ->unionAll(DB::table('refunds')->join('payments', 'payments.id', '=', 'refunds.payment_id')->join('orders', 'orders.id', '=', 'payments.order_id')
                ->where('refunds.status', 'recorded')->where('payments.status', 'captured')->selectRaw('orders.currency, -refunds.amount as value'));
        $revenue = DB::query()->fromSub($funds, 'ledger')->selectRaw('currency, SUM(value) as net')->groupBy('currency')->orderBy('currency')->get();
        $activity = DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.actor_id')->orderByDesc('audit_logs.id')->limit(12)
            ->get(['audit_logs.id', 'action', 'subject_type', 'subject_identifier', 'audit_logs.created_at', 'users.name as actor']);
        $automation = DB::table('automation_events')->selectRaw('COUNT(*) as total, COUNT(processed_at) as processed')->first();
        $automation->failed_deliveries = DB::table('webhook_deliveries')->where('status', 'failed')->count();

        return $this->result([
            'students' => $total, 'active_students' => $active, 'inactive_students' => $total - $active,
            'enrollments' => $enrolled, 'completed_enrollments' => $completed,
            'published_courses' => DB::table('courses')->where('status', 'published')->where('published_at', '<=', now())->count(),
            'pending_assignments' => DB::table('submissions')->whereIn('status', ['submitted', 'pending', 'pending_review'])->count(),
            'revenue' => $revenue, 'automation' => $automation, 'activity' => $activity,
        ]);
    }

    public function users(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'role' => ['nullable', Rule::in(array_keys(AccessControl::ROLES))],
            'status' => ['nullable', Rule::in(['active', 'suspended', 'unverified'])],
        ]);
        $query = User::query()->select('id', 'name', 'email', 'email_verified_at', 'suspended_at');
        if ($filters['q'] ?? null) {
            $pattern = '%'.$filters['q'].'%';
            $query->where(fn ($q) => $q->whereLike('name', $pattern)->orWhereLike('email', $pattern));
        }
        if ($filters['role'] ?? null) {
            $query->whereHas('userRoles', fn ($q) => $q->whereHas('role', fn ($role) => $role->where('slug', $filters['role']))
                ->where(fn ($valid) => $valid->whereNull('expires_at')->orWhere('expires_at', '>', now())));
        }
        match ($filters['status'] ?? null) {
            'active' => $query->whereNull('suspended_at')->whereNotNull('email_verified_at'),
            'suspended' => $query->whereNotNull('suspended_at'),
            'unverified' => $query->whereNull('suspended_at')->whereNull('email_verified_at'),
            default => null,
        };
        $page = $query->orderBy('id', 'desc')->paginate(20);
        $page->getCollection()->load('userRoles.role');

        return $this->result($page);
    }

    public function user(User $user): JsonResponse
    {
        return $this->result([
            'user' => $user->only('id', 'name', 'email', 'email_verified_at', 'suspended_at', 'created_at'),
            'profile' => $user->profile?->only('display_name', 'locale', 'timezone'),
            'roles' => $user->userRoles()->with('role')->get()->map(fn ($row) => [
                'slug' => $row->role->slug, 'expires_at' => $row->expires_at,
            ]),
            'audit' => DB::table('audit_logs')->where('subject_type', 'user')->where('subject_identifier', (string) $user->id)
                ->orderByDesc('id')->limit(30)->get(['id', 'action', 'actor_id', 'created_at']),
        ]);
    }

    public function updateUser(Request $request, User $user, AdminAudit $audit): JsonResponse
    {
        $input = $request->validate([
            'operation' => ['required', Rule::in(['grant', 'revoke', 'suspend', 'restore'])],
            'role' => ['required_if:operation,grant,revoke', Rule::in(array_diff(array_keys(AccessControl::ROLES), ['super-admin']))],
            'confirm' => ['required', 'accepted'],
        ]);
        $actor = $request->user();
        abort_if($actor->is($user), 403);
        DB::transaction(function () use ($actor, $user, $input, $audit): void {
            // Lock both identities in stable order so concurrent role/status writes cannot invalidate this authorization check.
            $locked = User::query()->whereKey([$actor->id, $user->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actor = $locked[$actor->id];
            $user = $locked[$user->id];
            abort_unless($actor->can('portal.admin'), 403);
            $roles = $user->userRoles()->with('role')->get()->pluck('role.slug');
            abort_if($roles->contains('super-admin'), 403);
            $super = $actor->userRoles()->whereHas('role', fn ($r) => $r->where('slug', 'super-admin'))
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists();
            if (in_array($input['operation'], ['grant', 'revoke'], true)) {
                abort_unless($super, 403);
                abort_unless($user->hasVerifiedEmail(), 422);
                $role = DB::table('roles')->where('slug', $input['role'])->value('id');
                if ($input['operation'] === 'grant') {
                    DB::table('user_roles')->upsert([
                        'user_id' => $user->id, 'role_id' => $role, 'assigned_by_id' => $actor->id,
                        'expires_at' => null, 'created_at' => now(), 'updated_at' => now(),
                    ], ['user_id', 'role_id'], ['assigned_by_id', 'expires_at', 'updated_at']);
                } else {
                    $user->userRoles()->where('role_id', $role)->delete();
                }
            } else {
                abort_if(! $super && $roles->diff(['student', 'learner'])->isNotEmpty(), 403);
                $suspending = $input['operation'] === 'suspend';
                $user->forceFill([
                    'suspended_at' => $suspending ? now() : null,
                    'credential_epoch' => $user->credential_epoch + 1,
                ])->save();
                $user->tokens()->delete();
                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $user->id)->delete();
                }
            }
            $audit->record($actor, 'admin.user.'.$input['operation'], 'user', $user->id, ['role' => $input['role'] ?? null]);
        });

        return $this->user($user->fresh());
    }

    private function result(mixed $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
