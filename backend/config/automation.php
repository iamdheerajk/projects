<?php

return [
    'web_push_public_key' => env('AUTOMATION_WEB_PUSH_PUBLIC_KEY'),
    'make_url' => env('AUTOMATION_MAKE_URL'),
    'outbound_key' => env('AUTOMATION_OUTBOUND_KEY'),
    'inbound_key' => env('AUTOMATION_INBOUND_KEY'),
    'dispatch_cron' => env('AUTOMATION_DISPATCH_CRON', '* * * * *'),
    'collect_cron' => env('AUTOMATION_COLLECT_CRON', '10 * * * *'),
    'first_lesson_hours' => max(1, (int) env('AUTOMATION_FIRST_LESSON_HOURS', 24)),
    'deadline_hours' => max(1, min(168, (int) env('AUTOMATION_DEADLINE_HOURS', 24))),
    'mentor_hours' => max(1, (int) env('AUTOMATION_MENTOR_HOURS', 24)),
];
