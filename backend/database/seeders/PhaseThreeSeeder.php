<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

class PhaseThreeSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('The Phase 3 seeder is for local development and tests.');
        }

        DB::transaction(function (): void {
            foreach (['learner', 'instructor', 'administrator'] as $role) {
                DB::table('roles')->insertOrIgnore([
                    'slug' => $role, 'name' => ucfirst($role), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            foreach (['html', 'css', 'javascript'] as $skill) {
                DB::table('skills')->insertOrIgnore([
                    'slug' => $skill, 'name' => strtoupper($skill), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            DB::table('courses')->insertOrIgnore([
                'slug' => 'sample-responsive-page',
                'title' => 'Sample project: responsive page',
                'summary' => 'A synthetic catalogue entry for development and API tests.',
                'status' => 'published', 'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }
}
