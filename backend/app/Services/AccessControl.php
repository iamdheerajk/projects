<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AccessControl
{
    public const ROLES = [
        'super-admin' => ['portal.admin', 'portal.instructor', 'portal.mentor', 'portal.projects', 'portal.provider', 'onboarding.manage-own'],
        'admin' => ['portal.admin'],
        'instructor' => ['portal.instructor'],
        'mentor' => ['portal.mentor'],
        'student' => ['onboarding.manage-own'],
        'project-manager' => ['portal.projects'],
        'project-provider' => ['portal.provider'],
    ];

    public function allows(User $user, string $permission): bool
    {
        return DB::table('user_roles')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'user_roles.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('user_roles.user_id', $user->id)
            ->where('permissions.slug', $permission)
            ->where(fn ($query) => $query->whereNull('user_roles.expires_at')->orWhere('user_roles.expires_at', '>', now()))
            ->exists();
    }

    public function grant(User $user, string $role): void
    {
        $roleId = DB::table('roles')->where('slug', $role)->value('id');
        DB::table('user_roles')->insertOrIgnore([
            'user_id' => $user->id, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
