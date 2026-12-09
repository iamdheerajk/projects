<?php

use App\Services\AccessControl;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (AccessControl::ROLES as $slug => $permissions) {
            $role = $this->ensure('roles', $slug);
            foreach ($permissions as $permission) {
                DB::table('role_permissions')->insertOrIgnore([
                    'role_id' => $role, 'permission_id' => $this->ensure('permissions', $permission),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        $student = DB::table('roles')->where('slug', 'student')->value('id');
        DB::table('users')->where(function ($query): void {
            $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('user_roles')
                ->whereColumn('user_roles.user_id', 'users.id'))
                ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')
                    ->whereColumn('user_roles.user_id', 'users.id')->where('roles.slug', 'learner')
                    ->where(fn ($active) => $active->whereNull('expires_at')->orWhere('expires_at', '>', now())));
        })->select('id')->chunkById(500, function ($users) use ($student): void {
            DB::table('user_roles')->insertOrIgnore($users->map(fn ($user) => [
                'user_id' => $user->id, 'role_id' => $student, 'created_at' => now(), 'updated_at' => now(),
            ])->all());
        });
    }

    public function down(): void
    {
        // Preserve role assignments and audit history when application code is rolled back.
    }

    private function ensure(string $table, string $slug): int
    {
        DB::table($table)->insertOrIgnore(['slug' => $slug, 'name' => str($slug)->replace(['-', '.'], ' ')->title()->toString(),
            'created_at' => now(), 'updated_at' => now()]);

        return DB::table($table)->where('slug', $slug)->value('id');
    }
};
