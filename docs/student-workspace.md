# Student workspace

The learner workspace uses verified first-party sessions and the Student capability. Laravel owns course discovery, enrollment, access, progress, assignments, and dashboard records. Next.js exports static page shells and reads protected data through the API. TanStack Query caches requests per mounted student workspace and invalidates them after successful writes. Zustand stores the selected focus countdown length in memory.

## Discovery and access

The catalogue searches course titles and summaries. It filters by category, difficulty and price and sorts by publication time, title, or duration. Price filters work across currencies without comparing currency amounts. Recommendations prioritize categories mapped from the learner's onboarding interests and exclude active or completed enrollments.

A published course with lessons can be self-enrolled when it is free. Paid courses require an existing entitlement, otherwise the **Purchase** panel records an enquiry and explicitly states that checkout is unavailable. Free re-enrollment cannot bypass revoked or expired access. Cancelled enrollments require support. The server recalculates entitlement on every lesson, download, and progress request. Older published marketing outlines without lessons remain discoverable.

My Learning groups enrolled, in-progress, and completed courses. The resume action prefers the most recent unfinished lesson, then the next incomplete lesson in curriculum order. Completed courses with valid access can be reviewed. Course completion is recorded when all current lessons are marked complete. Where eligible, a certificate can then be issued in the admin portal. Quizzes are shown in the course outline. Quiz attempts are outside this phase.

## Study sessions and dashboard

Start a study session from a lesson and use **Save and pause** or **Mark lesson complete** to record progress and the video position. The server records and caps a saved session at 30 minutes. Replaying a saved session leaves newer progress intact. Unfinished sessions abandoned on a different lesson contribute zero recorded time. Focus sessions are separate from lesson minutes. The timer is a target for the current browser view.

Weekly activity, daily goal and streak use saved learning sessions, allocated by profile time zone. Overlapping time is counted once. The streak can continue from yesterday before today's study. It uses up to 365 prior days. Today's mission is derived from whether a lesson was completed in the current local day. Upcoming deadlines use dated assignments the learner can access and has yet to submit. Scores and feedback are available after a review. Assignment deadlines in the course editor are entered in UTC.

The portal surfaces published project briefs and career articles, recorded skill evidence and achievements, unrevoked certificates, active announcements, and personal notifications. Projects and Career Studio provide read access to published information. Project applications and Community are outside this phase. Support uses the existing contact form.

## Deployment and testing

Apply the Phase 6 migration before deploying the frontend. Keep the media directory private and leave range requests enabled for video playback. The media routes rely on the same-site cookie setup described in [Authentication](authentication.md). API routes and request formats are in [OpenAPI](openapi.json). Use synthetic published courses, lessons, and grants when verifying this phase.
