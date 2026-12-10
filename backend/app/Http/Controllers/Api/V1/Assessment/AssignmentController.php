<?php

namespace App\Http\Controllers\Api\V1\Assessment;

use App\Events\AutomationOccurred;
use App\Services\Assessment\AssignmentEvidence;
use App\Services\LessonCompletion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AssignmentController
{
    public function __construct(private AssignmentEvidence $evidence, private LessonCompletion $completion) {}

    public function show(Request $request, int $assignment): JsonResponse
    {
        [$item, , $enrollment] = $this->evidence->entitled($request->user(), $assignment);

        return $this->result($this->payload($item, $enrollment->id));
    }

    public function change(Request $request, int $assignment): JsonResponse
    {
        $input = $request->validate([
            'action' => ['required', 'in:open,save,submit'], 'id' => ['nullable', 'integer', 'min:1'],
            'revision' => ['nullable', 'integer', 'min:0'], 'response' => ['nullable', 'string', 'max:6000'],
            'repository_url' => ['nullable', 'url:https', 'max:500', 'regex:#^https://github\.com/[A-Za-z0-9-]+/[A-Za-z0-9._-]+/?$#i'],
            'project_url' => ['nullable', 'url:https', 'max:500'],
            'code' => ['nullable', 'string', 'max:30000'],
        ]);
        if (isset($input['project_url'])) {
            $url = parse_url($input['project_url']);
            if (! $url || isset($url['user']) || isset($url['pass'])) {
                throw ValidationException::withMessages(['project_url' => 'Enter an HTTPS URL without credentials.']);
            }
        }
        $user = $request->user();

        return DB::transaction(function () use ($input, $user, $assignment): JsonResponse {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            [$item, $lesson, $enrollment] = $this->evidence->entitled($user, $assignment);
            $current = $this->evidence->active($item->id, $enrollment->id);
            $action = $input['action'];
            if ($action === 'open') {
                if (! $current || $current->status === 'revision_requested') {
                    abort_unless($this->evidence->mayWork($item, $current), 409, 'The submission deadline has passed.');
                    DB::table('submissions')->insert([
                        'assignment_id' => $item->id, 'enrollment_id' => $enrollment->id,
                        'attempt_number' => ($current?->attempt_number ?? 0) + 1, 'status' => 'draft', 'revision' => 1,
                        'response' => $current?->response, 'repository_url' => $current?->repository_url,
                        'project_url' => $current?->project_url, 'code' => $current?->code,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }

                return $this->result($this->payload($item, $enrollment->id));
            }
            abort_unless($current && (int) $current->id === (int) ($input['id'] ?? 0), 409);
            if ($action === 'submit' && $current->submitted_at) {
                return $this->result($this->payload($item, $enrollment->id));
            }
            abort_unless($current->status === 'draft' && (int) $current->revision === (int) ($input['revision'] ?? -1), 409);
            abort_unless($this->evidence->mayWork($item, $current), 409, 'The submission deadline has passed.');
            $values = array_intersect_key($input, array_flip(['response', 'repository_url', 'project_url', 'code']));
            abort_if(! $item->code_language && ! empty($values['code']), 422, 'This assignment does not include a coding exercise.');
            $resolved = $values + (array) $current;
            if ($action === 'submit') {
                if ($item->code_language && trim($resolved['code'] ?? '') === '') {
                    throw ValidationException::withMessages(['code' => 'Add your code before submitting.']);
                }
                $hasContent = collect(['response', 'repository_url', 'project_url', 'code'])->contains(fn ($key) => trim($resolved[$key] ?? '') !== '');
                if (! $hasContent && ! DB::table('submission_files')->where('submission_id', $current->id)->exists()) {
                    throw ValidationException::withMessages(['response' => 'Add text, a link, code or evidence before submitting.']);
                }
                $values += ['status' => 'submitted', 'submitted_at' => now()];
            }
            DB::table('submissions')->where('id', $current->id)->update($values + ['revision' => $current->revision + 1, 'updated_at' => now()]);
            if ($action === 'submit') {
                event(new AutomationOccurred('assignment.submitted', (string) $current->id, $user->id, ['assignment_id' => $item->id, 'submission_id' => $current->id]));
                $this->completion->reconcile($lesson, $enrollment);
            }

            return $this->result($this->payload($item, $enrollment->id));
        }, attempts: 3);
    }

    public function upload(Request $request, int $assignment): JsonResponse
    {
        $input = $request->validate([
            'id' => ['required', 'integer', 'min:1'], 'operation_key' => ['required', 'uuid'],
            'file' => ['required', File::types(['png', 'jpg', 'jpeg', 'webp', 'pdf', 'docx', 'txt', 'md'])->max(10 * 1024)],
        ]);
        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        abort_unless(in_array($extension, ['png', 'jpg', 'jpeg', 'webp', 'pdf', 'docx', 'txt', 'md'], true), 422);
        $disk = Storage::disk('local');
        $key = null;
        try {
            return DB::transaction(function () use ($request, $assignment, $input, $file, $extension, $disk, &$key): JsonResponse {
                DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
                [$item, , $enrollment] = $this->evidence->entitled($request->user(), $assignment);
                $active = $this->evidence->active($assignment, $enrollment->id);
                abort_unless($active && (int) $active->id === (int) $input['id'] && $active->status === 'draft'
                    && $this->evidence->mayWork($item, $active), 409);
                $files = DB::table('submission_files')->where('submission_id', $active->id);
                if ((clone $files)->where('operation_key', $input['operation_key'])->exists()) {
                    return $this->result($this->payload($item, $enrollment->id));
                }
                abort_if($files->count() >= 6, 422, 'A draft supports up to six files.');
                $key = $disk->putFileAs("assessment-evidence/$active->id", $file, Str::uuid().'.'.$extension);
                abort_unless($key, 503, 'The evidence could not be stored.');
                $original = preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $file->getClientOriginalName())));
                DB::table('submission_files')->insert([
                    'submission_id' => $active->id, 'storage_key' => $key, 'file_name' => Str::limit($original ?: "evidence.$extension", 180, ''),
                    'size_bytes' => $file->getSize(), 'operation_key' => $input['operation_key'], 'created_at' => now(), 'updated_at' => now(),
                ]);

                return $this->result($this->payload($item, $enrollment->id));
            });
        } catch (Throwable $error) {
            if ($key) {
                $disk->delete($key);
            }
            throw $error;
        }
    }

    public function remove(Request $request, int $assignment, int $file): JsonResponse
    {
        $key = DB::transaction(function () use ($request, $assignment, $file): ?string {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            [, , $enrollment] = $this->evidence->entitled($request->user(), $assignment);
            $active = $this->evidence->active($assignment, $enrollment->id);
            abort_unless($active && $active->status === 'draft', 409);
            $query = DB::table('submission_files')->where('id', $file)->where('submission_id', $active->id);
            $key = $query->value('storage_key');
            $query->delete();

            return $key;
        });
        if ($key && str_starts_with($key, 'assessment-evidence/')) {
            Storage::disk('local')->delete($key);
        }

        return $this->show($request, $assignment);
    }

    public function download(Request $request, int $assignment, int $submission, int $file): StreamedResponse
    {
        [, , $enrollment] = $this->evidence->entitled($request->user(), $assignment);
        abort_unless(DB::table('submissions')->where('assignment_id', $assignment)->where('enrollment_id', $enrollment->id)->where('id', $submission)->exists(), 404);

        return $this->evidence->download($submission, $file);
    }

    private function payload(object $item, int $enrollment): array
    {
        $current = $this->evidence->active($item->id, $enrollment);

        return [
            'id' => $item->id, 'title' => $item->title, 'instructions' => $item->instructions, 'due_at' => $item->due_at,
            'approval_required' => (bool) $item->approval_required, 'code_language' => $item->code_language, 'starter_code' => $item->starter_code,
            'can_work' => $this->evidence->mayWork($item, $current), 'skills' => $this->evidence->skills($item),
            'rubric' => $this->evidence->criteria($item->rubric_id), 'submission' => $current ? $this->evidence->submission($current) : null,
            'history' => DB::table('submissions')->where('assignment_id', $item->id)->where('enrollment_id', $enrollment)
                ->when($current, fn ($query) => $query->where('id', '!=', $current->id))->orderByDesc('attempt_number')->limit(20)
                ->get()->map($this->evidence->submission(...)),
        ];
    }

    private function result(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store');
    }
}
