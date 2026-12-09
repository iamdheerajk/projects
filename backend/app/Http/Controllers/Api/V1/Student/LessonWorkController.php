<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Services\StudentLearning;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LessonWorkController
{
    public function __construct(private StudentLearning $learning) {}

    public function notes(Request $request, int $lesson): JsonResponse
    {
        [, $enrollment] = $this->learning->requireLesson($request->user(), $lesson);
        $note = $this->noteQuery($enrollment->id, $lesson)->first();

        return $this->result(['body' => $note?->body ?? '', 'revision' => (int) ($note?->revision ?? 0)]);
    }

    public function saveNotes(Request $request, int $lesson): JsonResponse
    {
        $fields = $request->validate(['body' => ['present', 'nullable', 'string', 'max:12000'], 'revision' => ['required', 'integer', 'min:0']]);
        $body = $fields['body'] ?? '';

        return DB::transaction(function () use ($request, $lesson, $fields, $body): JsonResponse {
            DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();
            [, $enrollment] = $this->learning->requireLesson($request->user(), $lesson);
            $query = $this->noteQuery($enrollment->id, $lesson);
            $existing = $query->first();
            if ($existing && $existing->body === $body) {
                return $this->result(['body' => $body, 'revision' => (int) $existing->revision]);
            }
            abort_unless((int) ($existing?->revision ?? 0) === (int) $fields['revision'], 409);
            $revision = (int) $fields['revision'] + 1;
            $query->updateOrInsert(['enrollment_id' => $enrollment->id, 'lesson_id' => $lesson], [
                'body' => $body, 'revision' => $revision, 'created_at' => $existing?->created_at ?? now(), 'updated_at' => now(),
            ]);

            return $this->result(['body' => $body, 'revision' => $revision]);
        }, attempts: 3);
    }

    private function noteQuery(int $enrollment, int $lesson)
    {
        return DB::table('lesson_notes')->where('enrollment_id', $enrollment)->where('lesson_id', $lesson);
    }

    private function result(array $payload): JsonResponse
    {
        return response()->json(['data' => $payload])->header('Cache-Control', 'no-store');
    }
}
