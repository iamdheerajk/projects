<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\AccessControl;
use App\Services\StudentLearning;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LessonSupportController
{
    public function student(Request $request, int $lesson, StudentLearning $learning): JsonResponse
    {
        $learning->requireLesson($request->user(), $lesson);

        return $this->result($this->tickets()->where('user_id', $request->user()->id)->where('lesson_id', $lesson)->latest('id')->limit(20)
            ->get(['id', 'body', 'status', 'reply', 'created_at']));
    }

    public function ask(Request $request, int $lesson, StudentLearning $learning): JsonResponse
    {
        [$row] = $learning->requireLesson($request->user(), $lesson);
        $fields = $request->validate(['body' => ['required', 'string', 'max:3000'], 'operation_key' => ['required', 'uuid']]);
        DB::table('support_tickets')->insertOrIgnore([
            'user_id' => $request->user()->id, 'lesson_id' => $lesson, 'subject' => $row->title,
            'body' => $fields['body'], 'operation_key' => $fields['operation_key'], 'status' => 'open',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->student($request, $lesson, $learning);
    }

    public function inbox(Request $request, AccessControl $access): JsonResponse
    {
        $request->validate(['page' => ['nullable', 'integer', 'between:1,10000']]);

        return $this->result($this->staffQuery($request, $access)->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
            ->latest('id')->paginate(15, ['id', 'subject', 'body', 'status', 'reply', 'created_at']));
    }

    public function reply(Request $request, int $ticket, AccessControl $access): JsonResponse
    {
        $fields = $request->validate(['reply' => ['required', 'string', 'max:6000']]);

        return DB::transaction(function () use ($request, $ticket, $access, $fields): JsonResponse {
            $ticketQuery = $this->staffQuery($request, $access)->where('id', $ticket);
            $row = $ticketQuery->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_if($row->status !== 'open' && $row->reply !== $fields['reply'], 409);
            if ($row->status === 'open') {
                DB::table('notifications')->insert(['user_id' => $row->user_id, 'type' => 'support', 'title' => 'Support ticket answered', 'body' => 'Your support ticket has a reply.', 'created_at' => now(), 'updated_at' => now()]);
                $ticketQuery->update(['status' => 'answered', 'reply' => $fields['reply'],
                    'assignee_id' => $request->user()->id, 'updated_at' => now()]);
            }

            return $this->result(['answered' => true]);
        }, attempts: 3);
    }

    private function tickets()
    {
        return DB::table('support_tickets')->whereNotNull('lesson_id');
    }

    private function staffQuery(Request $request, AccessControl $access)
    {
        $user = $request->user();
        $admin = $access->allows($user, 'portal.admin');
        abort_unless($admin || $access->allows($user, 'portal.mentor'), 403);
        $query = DB::table('support_tickets');

        return $admin ? $query : $query->whereNotNull('lesson_id')->where(fn ($q) => $q->whereNull('assignee_id')->orWhere('assignee_id', $user->id));
    }

    private function result(mixed $payload): JsonResponse
    {
        return response()->json(['data' => $payload])->header('Cache-Control', 'no-store');
    }
}
