<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LegacyCourseImport
{
    public function import(object $projection): void
    {
        $content = json_decode($projection->content, true, flags: JSON_THROW_ON_ERROR);
        if (DB::table('courses')->where('slug', $projection->slug)->exists()) {
            return;
        }
        $course = DB::table('courses')->insertGetId([
            'slug' => $projection->slug, 'title' => $content['title'], 'summary' => $content['summary'],
            'description' => $content['description'], 'difficulty' => strtolower($content['level']),
            'prerequisites' => $content['prerequisites'], 'outcomes' => json_encode($content['outcomes']),
            'status' => $projection->published ? 'published' : 'draft',
            'published_at' => $projection->published ? ($projection->created_at ?? now()) : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $slug = Str::slug($content['category']);
        DB::table('categories')->insertOrIgnore(['slug' => $slug, 'name' => $content['category'], 'created_at' => now(), 'updated_at' => now()]);
        DB::table('course_categories')->insert([
            'course_id' => $course, 'category_id' => DB::table('categories')->where('slug', $slug)->value('id'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
