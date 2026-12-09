<?php

namespace Database\Seeders;

use App\Models\PublicCourse;
use App\Services\LegacyCourseImport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class PublicCourseSeeder extends Seeder
{
    public function run(): void
    {
        $courses = File::json(resource_path('marketing/courses.json'));

        foreach ($courses as $position => $course) {
            $projection = PublicCourse::firstOrCreate(['slug' => $course['slug']], [
                'content' => $course,
                'published' => true,
                'position' => $position,
            ]);
            if (Schema::hasColumn('courses', 'description')) {
                app(LegacyCourseImport::class)->import((object) ($projection->getAttributes()));
            }
        }
    }
}
