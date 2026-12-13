<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Events\AutomationOccurred;
use App\Models\User;
use App\Services\AdminAudit;
use App\Services\EntitlementLedger;
use App\Services\ProfessionalIdentity;
use App\Services\Video\Objects;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class OperationsController
{
    private const TABLES = [
        'enrollments' => ['enrollments', ['id', 'user_id', 'course_id', 'status', 'enrolled_at']],
        'orders' => ['orders', ['id', 'user_id', 'status', 'currency', 'total', 'gateway_mode', 'created_at']],
        'payments' => ['payments', ['id', 'order_id', 'provider', 'external_id', 'amount', 'status', 'created_at']],
        'announcements' => ['announcements', ['id', 'title', 'body', 'published_at', 'expires_at']],
        'assessments' => ['submissions', ['id', 'assignment_id', 'enrollment_id', 'attempt_number', 'status', 'submitted_at', 'response']],
        'certificates' => ['certificates', ['id', 'user_id', 'course_id', 'project_id', 'serial', 'issued_at', 'revoked_at']],
        'video-assets' => ['video_assets', ['id', 'original_name', 'duration_seconds', 'status', 'delivery', 'attempts', 'processing_error']],
        'settings' => ['application_settings', ['id', 'key', 'value', 'updated_at']],
        'categories' => ['categories', ['id', 'name', 'slug']],
        'skills' => ['skills', ['id', 'name', 'slug']],
    ];

    private const SETTINGS = ['support_email', 'course_help_text', 'contact_message'];

    public function index(string $resource): JsonResponse
    {
        abort_unless(isset(self::TABLES[$resource]), 404);
        [$table, $columns] = self::TABLES[$resource];
        $query = DB::table($table);
        if ($resource === 'settings') {
            $query->whereIn('key', self::SETTINGS);
        }
        if ($resource === 'assessments') {
            $query->leftJoin('assignments', 'assignments.id', '=', 'submissions.assignment_id')
                ->addSelect('assignments.title as assignment_title', 'assignments.instructions');
            $columns = array_merge($query->columns, array_map(fn ($column) => 'submissions.'.$column, $columns));
        }
        $page = $query->select($columns)->orderByDesc($table.'.id')->paginate(20);

        return $this->result($page);
    }

    public function change(Request $request, string $resource, AdminAudit $audit): JsonResponse
    {
        $actor = $request->user();
        abort_unless(in_array($resource, ['enrollments', 'announcements', 'assessments', 'certificates', 'settings', 'categories', 'skills', 'orders'], true), 405);
        $id = DB::transaction(function () use ($request, $resource, $actor, $audit) {
            $id = match ($resource) {
                'enrollments' => $this->enrollment($request),
                'announcements' => $this->announcement($request),
                'assessments' => $this->review($request, $actor),
                'certificates' => $this->certificate($request),
                'settings' => $this->setting($request, $actor),
                'categories', 'skills' => $this->taxonomy($request, $resource),
                'orders' => $this->cancelOrder($request),
            };
            $audit->record($actor, 'admin.'.$resource.'.updated', $resource, $id);

            return $id;
        }, attempts: 3);

        return $this->result(['id' => $id]);
    }

    public function uploadVideo(Request $request, AdminAudit $audit): JsonResponse
    {
        abort_if(app(Objects::class)->enabled(), 410, 'Use direct video uploads.');
        $fields = $request->validate([
            'file' => ['required', 'file', 'mimes:mp4,webm', 'max:102400'],
            'duration_seconds' => ['nullable', 'integer', 'between:1,86400'],
        ]);
        $file = $request->file('file')->store('course-videos', 'local');
        abort_unless($file, 500);
        try {
            $id = DB::transaction(function () use ($file, $fields, $request, $audit): int {
                $id = $this->add('video_assets', ['storage_key' => $file, 'duration_seconds' => $fields['duration_seconds'] ?? null, 'status' => 'ready']);
                $audit->record($request->user(), 'admin.video.uploaded', 'video_asset', $id);

                return $id;
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($file);
            throw $error;
        }

        return $this->result(['id' => $id], 201);
    }

    public function previewVideo(int $video)
    {
        $row = DB::table('video_assets')->where('status', 'ready')->where('delivery', 'local')->find($video);
        abort_unless($row && str_starts_with($row->storage_key, 'course-videos/') && Storage::disk('local')->exists($row->storage_key), 404);

        return Storage::disk('local')->download($row->storage_key, null, ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function enrollment(Request $request): int
    {
        if ($request->input('operation') === 'cancel') {
            $fields = $request->validate(['id' => ['required', 'integer'], 'confirm' => ['required', 'accepted']]);
            $row = DB::table('enrollments')->lockForUpdate()->find($fields['id']);
            abort_unless($row, 404);
            abort_if($row->status === 'completed' || DB::table('course_access_sources')->where('user_id', $row->user_id)
                ->where('course_id', $row->course_id)->where('source', 'razorpay')->exists(), 409, 'Use Commerce to manage purchase-linked access.');
            DB::table('enrollments')->where('id', $row->id)->update(['status' => 'cancelled', 'updated_at' => now()]);

            return $row->id;
        }
        $fields = $request->validate(['operation' => ['required', Rule::in(['enroll'])], 'user_id' => ['required', 'integer', 'exists:users,id'],
            'course_id' => ['required', 'integer', Rule::exists('courses', 'id')->where('status', 'published')],
        ]);
        $course = DB::table('courses')->where('id', $fields['course_id'])->lockForUpdate()->first();
        abort_unless($course && $course->status === 'published', 409);
        $student = User::query()->lockForUpdate()->findOrFail($fields['user_id']);
        abort_unless($student->can('onboarding.manage-own'), 422);
        $entry = DB::table('enrollments')->where('user_id', $student->id)->where('course_id', $fields['course_id']);
        $row = $entry->first();
        if (! $row) {
            $id = $this->add('enrollments', ['user_id' => $student->id, 'course_id' => $fields['course_id'], 'status' => 'active', 'enrolled_at' => now()]);
            event(new AutomationOccurred('course.enrolled', "{$student->id}:{$fields['course_id']}", $student->id, ['course_id' => $fields['course_id']]));
        } else {
            $id = $row->id;
            if ($row->status === 'cancelled') {
                $entry->update(['status' => 'active', 'updated_at' => now()]);
            }
        }
        if (! DB::table('course_entitlements')->where('user_id', $student->id)->where('course_id', $fields['course_id'])->exists()) {
            $accessDays = $course->access_days;
            app(EntitlementLedger::class)->change($student->id, $fields['course_id'], 'granted', 'manual-enrollment-'.$id, 'Manual enrollment', $request->user()->id, $accessDays ? now()->addDays($accessDays) : null);
        }

        return $id;
    }

    private function announcement(Request $request): int
    {
        $operation = $request->validate(['operation' => ['required', Rule::in(['save', 'publish', 'archive'])]])['operation'];
        if ($operation === 'save') {
            $fields = $request->validate(['id' => ['nullable', 'integer'], 'title' => ['required', 'string', 'max:180'], 'body' => ['required', 'string', 'max:12000']]);
            if ($fields['id'] ?? null) {
                $query = DB::table('announcements')->where('id', $fields['id']);
                abort_unless($query->lockForUpdate()->first(), 404);
                $query->update(['title' => $fields['title'], 'body' => $fields['body'], 'updated_at' => now()]);

                return $fields['id'];
            }

            return $this->add('announcements', ['title' => $fields['title'], 'body' => $fields['body'], 'author_id' => $request->user()->id]);
        }
        $id = $request->validate(['id' => ['required', 'integer'], 'confirm' => ['required', 'accepted']])['id'];
        $query = DB::table('announcements')->where('id', $id);
        abort_unless($query->lockForUpdate()->first(), 404);
        $query->update($operation === 'publish' ? ['published_at' => now(), 'expires_at' => null, 'updated_at' => now()]
            : ['expires_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function review(Request $request, User $actor): int
    {
        $fields = $request->validate([
            'id' => ['required', 'integer'], 'score' => ['required', 'numeric', 'between:0,100', 'decimal:0,2'],
            'feedback' => ['required', 'string', 'max:12000'],
        ]);
        $submission = DB::table('submissions')->lockForUpdate()->find($fields['id']);
        abort_unless($submission, 404);
        $definition = DB::table('assignments')->find($submission->assignment_id);
        abort_if($submission->revision || $definition->rubric_id || $definition->approval_required ||
            $definition->project_id || DB::table('assignment_skills')->where('assignment_id', $definition->id)->exists(),
            409, 'Use the assessment review workspace.');
        abort_unless(in_array($submission->status, ['submitted', 'pending', 'pending_review', 'reviewed'], true), 409);
        DB::table('submission_reviews')->upsert([
            'submission_id' => $submission->id, 'reviewer_id' => $actor->id, 'score' => $fields['score'], 'feedback' => $fields['feedback'],
            'created_at' => now(), 'updated_at' => now(),
        ], ['submission_id', 'reviewer_id'], ['score', 'feedback', 'updated_at']);
        DB::table('submissions')->where('id', $submission->id)->update(['status' => 'reviewed', 'updated_at' => now()]);

        return $submission->id;
    }

    private function certificate(Request $request): int
    {
        $operation = $request->validate(['operation' => ['required', Rule::in(['issue', 'revoke'])], 'id' => ['required', 'integer']]);
        if ($operation['operation'] === 'revoke') {
            $request->validate(['confirm' => ['required', 'accepted']]);
            $row = DB::table('certificates')->lockForUpdate()->find($operation['id']);
            abort_unless($row, 404);
            DB::table('certificates')->where('id', $row->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);

            return $row->id;
        }
        $kind = $request->validate(['subject' => ['sometimes', Rule::in(['project', 'course'])]])['subject'] ?? 'course';
        if ($kind === 'project') {
            $proof = app(ProfessionalIdentity::class)->projects()->where('item.id', $operation['id'])
                ->where('project.status', 'completed')->lockForUpdate()->first(['member.user_id', 'project.id', 'project.title']);
            abort_unless($proof, 422, 'A completed project and approved, permission-cleared evidence are required.');
            $subject = ['project_id' => $proof->id];
            $student = $proof->user_id;
            $title = $proof->title;
        } else {
            $row = DB::table('enrollments')->lockForUpdate()->find($operation['id']);
            abort_unless($row && $row->status === 'completed', 422);
            $title = DB::table('courses')->where('id', $row->course_id)->where('certificate_eligible', true)->value('title');
            abort_unless($title, 422);
            $subject = ['course_id' => $row->course_id];
            $student = $row->user_id;
        }
        $recipient = DB::table('users')->where('id', $student)->lockForUpdate()->first();
        $current = DB::table('certificates')->where($subject)->where('user_id', $student)->whereNull('revoked_at')->lockForUpdate()->first();
        if ($current) {
            return $current->id;
        }
        $id = $this->add('certificates', $subject + [
            'user_id' => $student, 'subject_title' => $title, 'recipient_name' => $recipient->name, 'serial' => (string) Str::uuid(), 'issued_at' => now(),
        ]);
        event(new AutomationOccurred('certificate.issued', (string) $id, $student, ['certificate_id' => $id] + $subject));

        return $id;
    }

    private function setting(Request $request, User $actor): int
    {
        $fields = $request->validate(['key' => ['required', Rule::in(self::SETTINGS)], 'value' => ['required', 'string', 'max:1000']]);
        if ($fields['key'] === 'support_email') {
            $request->validate(['value' => ['email:rfc', 'max:254']]);
        }
        DB::table('application_settings')->upsert([
            'key' => $fields['key'], 'value' => json_encode($fields['value'], JSON_THROW_ON_ERROR), 'updated_by_id' => $actor->id,
            'created_at' => now(), 'updated_at' => now(),
        ], ['key'], ['value', 'updated_by_id', 'updated_at']);

        return DB::table('application_settings')->where('key', $fields['key'])->value('id');
    }

    private function taxonomy(Request $request, string $table): int
    {
        return $this->add($table, $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique($table, 'slug')],
        ]));
    }

    private function cancelOrder(Request $request): int
    {
        $fields = $request->validate(['id' => ['required', 'integer'], 'confirm' => ['required', 'accepted'], 'operation' => ['required', Rule::in(['cancel'])]]);
        $row = DB::table('orders')->lockForUpdate()->find($fields['id']);
        abort_unless($row, 404);
        abort_unless(! $row->gateway_mode && $row->status === 'pending' && ! DB::table('payments')->where('order_id', $row->id)->exists(), 409);
        DB::table('orders')->where('id', $row->id)->update(['status' => 'cancelled', 'updated_at' => now()]);

        return $row->id;
    }

    private function add(string $table, array $data): int
    {
        return DB::table($table)->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
    }

    private function result(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status)->header('Cache-Control', 'no-store');
    }
}
