<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\MarketingSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MarketingController extends Controller
{
    public function store(MarketingSubmission $request): JsonResponse
    {
        $data = $request->validated();
        $email = Str::lower($data['email']);
        $attribution = json_encode($data['attribution'] ?? (object) [], JSON_THROW_ON_ERROR);
        $timestamp = now();

        if ($request->routeIs('api.v1.newsletter')) {
            DB::table('newsletter_subscriptions')->upsert([
                'email' => $email,
                'attribution' => $attribution,
                'subscribed_at' => $timestamp,
            ], ['email'], ['email']);
        } else {
            DB::table('public_enquiries')->insert([
                'kind' => $request->routeIs('api.v1.course-interest') ? 'course' : 'contact',
                'email' => $email,
                'name' => $data['name'] ?? null,
                'topic' => $data['topic'] ?? null,
                'course_slug' => $data['course_slug'] ?? null,
                'message' => $data['message'] ?? null,
                'attribution' => $attribution,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);
        }

        return response()->json(['data' => ['received' => true]], 202)->header('Cache-Control', 'no-store');
    }
}
