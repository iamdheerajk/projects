# Student engagement

Students can open **Learning progress** from the dashboard or student navigation. The dashboard shows today’s mission, the current streak and a weekly summary. The progress page includes 30 days of study and outcomes, all-time counts, badges, course and verified-skill milestones, recovery actions, and goal and reminder preferences.

## Evidence and rewards

| Server record | XP | Deduplication |
| --- | ---: | --- |
| Lesson completed by the learning engine | 10 | Enrollment and lesson |
| First passing grade on a quiz | 15 | Enrollment and quiz |
| Assignment or practical challenge approved or graded | 25 | Enrollment and assignment |
| First instructor-verified evidence for a skill | 30 | Learner and skill |
| Course completed by the learning engine | 50 | Enrollment and course |

The backend reconciles rewards from persisted evidence when the student loads the dashboard or progress report. It serializes updates for each learner and stores a unique key for each XP transaction. Badges recognize first evidence in each reward category. XP and badges persist through breaks. A streak reflects consecutive local dates with a recorded learning outcome, including meaningful feedback outcomes. The current streak can continue through the following day, and the longest streak remains visible.

The weekly goal defaults to three outcomes and counts completed lessons, first passing quiz grades and first assignment or practical submissions. Weeks run Monday through Sunday in the profile time zone, with UTC as the default. Repeat attempts and resubmissions preserve the original credited outcome. The calendar also reports study minutes, using observed lesson activity and legacy recorded study sessions. It merges overlapping sessions and splits them at the learner’s local midnight. Study time contributes to a study mission and engagement suggestions without granting XP.

Missions rotate through available work from up to five recently used, entitled enrollments. The engine considers progress, ready lesson content, deadlines, attempt limits and goal preferences. It persists one mission per learner and local date and uses today’s recorded evidence to mark completion. Time-based missions use the learner’s daily goal up to 20 minutes, with a 20-minute fallback if study is the only suggested task. Recent missions can be reconciled on a later visit. The interface shows a next action only while it remains available.

## Recovery rules

The rules use enrollment age, learning outcomes and recorded study on distinct local dates. Learners can see the configured thresholds in the report.

| Default rule | State or action |
| --- | --- |
| Enrollment began in the last three local dates | Getting started |
| Work is underway | Learning underway |
| At least three activity dates in the last seven | Learning regularly |
| Five local days since last activity or enrollment | Suggest a lighter step |
| Fourteen local days since last activity or enrollment | Offer help restarting |
| Activity resumed after at least fourteen quiet days | Welcome back for two local dates |
| No accessible active enrollment, with a recorded course completion | Course completed |

A study date qualifies for these suggestions at five recorded minutes. Recovery may suggest resuming an unfinished lesson, a shorter video or five minutes of study, a smaller daily goal, exact assignment feedback, or lesson mentor support. These rules are deterministic and use Academy learning activity.

Set optional thresholds in the backend environment using the `ENGAGEMENT_*` variables in `backend/.env.example`. Laravel clamps the effective lighter-step threshold below the inactivity threshold.

## Operations

1. Apply the Laravel migrations. For older completed enrollments the migration uses the latest lesson completion where available, then the enrollment update timestamp or enrollment date. The API pod and all writers should run the same migration set.
2. Keep Laravel’s scheduler running using the existing hosting cron. `engagement:remind` runs daily at 09:00 in the application time zone. The same Artisan command can run manually against an isolated test database.
3. The reminder job checks consent, account access, current entitlement and inactivity before inserting an in-app notification. It sends at most one reminder per break and enforces a minimum 14-day cooldown. Turning the preference off stops future delivery. Consent changes are recorded in `communication_consents`.
4. Apply Academy retention rules to the underlying activity, evidence and notification records. The report shows a rolling 30-day calendar, reads recorded study sessions from the past year, and retains durable reward and badge entries. Removing evidence under an approved deletion policy can change historical counts and streaks.

The session-authenticated API exposes `GET /api/v1/student/engagement` and `POST /api/v1/student/engagement/preferences`. See the [OpenAPI contract](openapi.json).
