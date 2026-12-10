<?php

return [
    'new_days' => max(1, (int) env('ENGAGEMENT_NEW_DAYS', 3)),
    'falling_behind_days' => max(1, (int) env('ENGAGEMENT_FALLING_BEHIND_DAYS', 5)),
    'inactive_days' => max(2, (int) env('ENGAGEMENT_INACTIVE_DAYS', 14)),
    'regular_days' => min(7, max(1, (int) env('ENGAGEMENT_REGULAR_DAYS', 3))),
    'returning_days' => max(1, (int) env('ENGAGEMENT_RETURNING_DAYS', 2)),
    'study_minutes' => max(1, (int) env('ENGAGEMENT_STUDY_MINUTES', 5)),
    'reminder_cooldown_days' => max(14, (int) env('ENGAGEMENT_REMINDER_COOLDOWN_DAYS', 14)),
];
