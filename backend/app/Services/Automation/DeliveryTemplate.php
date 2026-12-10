<?php

namespace App\Services\Automation;

use App\Models\User;
use App\Services\Engagement\Outcomes;
use Illuminate\Support\Carbon;

final class DeliveryTemplate
{
    public function __construct(private Outcomes $outcomes) {}

    public function body(object $scenario, object $event, User $recipient): string
    {
        $zone = $recipient->profile?->timezone ?? 'UTC';
        $refs = json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR)['references'];
        if ($scenario->key === 'deadline') {
            return $scenario->body."\n\nDue ".Carbon::parse($refs['due_at'], 'UTC')->setTimezone($zone)->format('M j, Y H:i T').'.';
        }
        if ($scenario->key !== 'weekly_progress') {
            return $scenario->body;
        }
        $end = Carbon::parse($event->created_at, 'UTC')->setTimezone($zone)->startOfWeek(Carbon::MONDAY)->utc();
        $start = $end->copy()->setTimezone($zone)->subWeek()->utc();
        $counts = $this->outcomes->forStudent($recipient->id)->whereBetween('occurred_at', [$start->toDateTimeString(), $end->copy()->subSecond()->toDateTimeString()])->countBy('kind');
        $submissions = $counts->get('assignment', 0) + $counts->get('practical', 0);

        return $scenario->body."\n\nLast week: ".$counts->get('lesson', 0).' lessons completed, '.$counts->get('quiz', 0)." quizzes passed, and $submissions submissions.";
    }
}
