<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MarketingSubmission extends FormRequest
{
    public function rules(): array
    {
        $rules = [
            'email' => ['required', 'email:rfc', 'max:254'],
            'attribution' => ['sometimes', 'array:landing_path,utm_source,utm_medium,utm_campaign,utm_term,utm_content,utm_id,ref'],
            'attribution.landing_path' => ['sometimes', 'string', 'max:200', 'regex:~^/(?!/)[a-zA-Z0-9/_-]*$~'],
            'attribution.ref' => ['sometimes', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
        ];

        foreach (['source', 'medium', 'campaign', 'term', 'content', 'id'] as $key) {
            $rules["attribution.utm_{$key}"] = ['sometimes', 'string', 'max:100'];
        }

        return $rules + match ($this->route()->getName()) {
            'api.v1.newsletter' => ['consent' => ['required', 'accepted']],
            'api.v1.course-interest' => [
                'course_slug' => ['required', 'string', 'max:100', Rule::exists('public_courses', 'slug')->where('published', true)],
                'name' => ['nullable', 'string', 'max:100'],
            ],
            default => [
                'name' => ['required', 'string', 'max:100'],
                'topic' => ['required', Rule::in(['Courses', 'Projects', 'Workshops', 'Career development', 'Privacy and billing', 'Other'])],
                'message' => ['required', 'string', 'max:3000'],
            ],
        };
    }
}
