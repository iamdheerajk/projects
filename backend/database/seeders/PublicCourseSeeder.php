<?php

namespace Database\Seeders;

use App\Models\PublicCourse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class PublicCourseSeeder extends Seeder
{
    public function run(): void
    {
        $courses = File::json(resource_path('marketing/courses.json'));

        foreach ($courses as $position => $course) {
            PublicCourse::firstOrCreate(['slug' => $course['slug']], [
                'content' => $course,
                'published' => true,
                'position' => $position,
            ]);
        }
    }
}
