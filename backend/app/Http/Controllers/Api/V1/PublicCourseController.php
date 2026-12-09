<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PublicCourse;
use Illuminate\Http\JsonResponse;

class PublicCourseController extends Controller
{
    public function index(): JsonResponse
    {
        $courses = PublicCourse::query()->where('published', true)->orderBy('position')->orderBy('slug')->get();

        return response()->json(['data' => $courses->map(fn (PublicCourse $course) => $course->content)->all()]);
    }

    public function show(string $slug): JsonResponse
    {
        $course = PublicCourse::query()->where('published', true)->findOrFail($slug);

        return response()->json(['data' => $course->content]);
    }
}
