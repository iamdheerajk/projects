<?php

namespace App\Services\Engagement;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class StudyActivity
{
    public function seconds(User $user, Carbon $today): array
    {
        $timezone = $today->timezone;
        $from = $today->copy()->subDays(365)->utc();
        $legacy = DB::table('learning_sessions')->join('enrollments', 'enrollments.id', '=', 'learning_sessions.enrollment_id')
            ->where('enrollments.user_id', $user->id)->whereNull('learning_sessions.client_key')
            ->whereColumn('ended_at', '>', 'started_at')->where('ended_at', '>=', $from)->get(['started_at', 'ended_at']);
        $observed = DB::table('learning_activity')->join('learning_sessions', 'learning_sessions.id', '=', 'learning_activity.learning_session_id')
            ->join('enrollments', 'enrollments.id', '=', 'learning_sessions.enrollment_id')->where('enrollments.user_id', $user->id)
            ->where('learning_activity.ended_at', '>=', $from)->get(['learning_activity.started_at', 'learning_activity.ended_at']);
        $sessions = $legacy->concat($observed)->sortBy('started_at');
        $days = [];
        $last = 0;
        foreach ($sessions as $session) {
            $start = max(Carbon::parse($session->started_at, 'UTC')->timestamp, $last);
            $end = min(now()->timestamp, Carbon::parse($session->ended_at, 'UTC')->timestamp);
            $last = max($end, $last);
            for ($cursor = $start; $cursor < $end;) {
                $local = Carbon::createFromTimestamp($cursor, $timezone);
                $boundary = min($end, $local->copy()->startOfDay()->addDay()->timestamp);
                $date = $local->toDateString();
                $days[$date] = ($days[$date] ?? 0) + ($boundary - $cursor);
                $cursor = $boundary;
            }
        }

        return $days;
    }
}
