# Learning engine and Focus Zone

Students enter a lesson from My Learning, the dashboard or the course catalogue. The static route `/learn/?lesson=<id>` uses the existing session and verifies entitlement through Laravel. Earlier `/student/focus/?lesson=<id>` links still open lessons. The public sample remains at `/learn/`. The lesson view includes a collapsible curriculum, module checkpoints, adjacent lessons, HLS or local video, private notes, resources, knowledge checks, practical submissions and a lesson support inbox.

## Progress and completion

Laravel keeps the last accepted resume position apart from verification evidence. Each browser instance starts a study session with a unique client key. The latest session owns writes for that learner. Checkpoints use monotonically increasing sequence numbers and include the resume position and observed media intervals in milliseconds. Duplicate, out-of-order and closed-session writes leave saved progress intact. A client can reconnect after ten minutes without a checkpoint or when another tab supersedes its session. A session started for a different video asset cannot credit the replacement.

The browser batches progress about every 20 seconds when visible, also sends on pause and video end, and makes a best-effort submission when hidden or when leaving the page. Seeking changes the resume position but does not credit skipped playback. The backend clips intervals to the recorded duration, merges overlaps and caps credit by elapsed server time at up to 2× playback. Browser media events are evidence of playback. They cannot establish attention or resist a fully controlled client. Some last updates can be lost if a browser kills the page or disconnects before a checkpoint arrives.

All lessons currently count toward course completion. A text lesson requires a reading acknowledgement. A video lesson requires 90% unique coverage of a ready video with a recorded duration. Required knowledge checks use a 70% pass mark and are graded in Laravel without sending answer keys. Practical work and assignments count once submitted, including while review is pending. A learner earns new course completion only after all lesson requirements pass. The migration preserves existing completions and resume positions.

Study activity uses visible checkpoint windows, capped at 35 seconds each, and preserves prior study-session totals. The learner’s dashboard and Focus Zone show today’s goal and a recommended lesson based on current enrollments and progress. Focus timer time is displayed separately from observed learning activity.

## Focus and privacy

Choose 25 minutes, 50 minutes or a custom 1–120 minute interval, with an optional session goal. Pause, resume and finish apply to the current server-side revision. The timer keeps its state after reload, pauses count separately, and finishing shows focused time and an optional five-minute break. The lesson view supports fullscreen where the browser allows it and a quiet layout as a fallback.

A learner may opt in to a reminder when returning to a lesson after it was hidden for at least five seconds. The reminder uses this page’s visibility events and stays in the browser. Activity tracking measures time on the lesson page. Browser visibility events provide no information about other sites or applications.

Notes are private to the learner and protected by a revision check. Mentors answer lesson questions at `/mentor/`, and admins have the same inbox at `/admin/mentor/`. A question is visible to the learner and the eligible support staff. Once answered, the mentor who handled it and admins can view it in the staff inbox. Each ticket stores one reply. Learners can send a follow-up question from the lesson. Help requests and private notes stay in the database and are excluded from public course data.

## Deployment and checks

Run the Laravel migration before deploying the new web export. Existing same-site session and CSRF configuration applies. For video lessons, verify that Phase 7 playback is configured and that older video rows have a trusted duration. New FFmpeg jobs record the exact duration in milliseconds. Re-encode short legacy clips if their rounded duration prevents students from meeting the coverage threshold. The versioned routes and request contracts are in [OpenAPI](openapi.json).

Run Laravel tests on SQLite and MySQL or MariaDB, and run the web lint, format, tests, production build and TypeScript check. Verify text and video lesson completion, a stale progress replay, quiz scoring, a practical submission, private notes, a mentor reply, and pause/reload/resume for the focus timer. The database fixtures in the tests are synthetic.
