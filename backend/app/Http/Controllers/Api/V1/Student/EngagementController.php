<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Services\Engagement\Engagement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class EngagementController
{
    public function show(Request $request, Engagement $engagement): JsonResponse
    {
        return response()->json(['data' => $engagement->report($request->user())])->header('Cache-Control', 'no-store');
    }

    public function preferences(Request $request, Engagement $engagement): JsonResponse
    {
        $fields = $request->validate([
            'daily_minutes' => ['sometimes', 'integer', 'between:5,240'],
            'weekly_outcomes' => ['sometimes', 'integer', 'between:1,20'],
            'reminders' => ['sometimes', 'boolean'],
        ]);
        $engagement->preferences($request->user(), $fields);

        return response()->json(['data' => ['saved' => true]])->header('Cache-Control', 'no-store');
    }
}
