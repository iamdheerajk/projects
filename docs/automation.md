# Automation and student communication

Laravel records business events synchronously in the action’s database transaction. A rollback removes both the action and its outbox entry. Operation keys deduplicate business events and opaque event and delivery UUIDs remain stable across retries. Scheduled reminders enter the same outbox.

```mermaid
flowchart LR
  A[Business action] --> B[Laravel event]
  B --> C[(Database outbox)]
  C --> D[Scheduled dispatcher]
  D --> N[In-app notification]
  D --> M[Make.com]
  M -->|Signed claim| D
  M --> P[Communication provider]
  P -->|Receipt via Make| L[(Delivery log)]
  N --> L
```

## Application setup

1. Apply the migrations. Use Laravel’s existing hosting cron to invoke `php artisan schedule:run` every minute. The collector runs hourly at ten minutes past the hour and the dispatcher runs each minute by default. Verify with `php artisan schedule:list`.
2. Use **Admin → Automation** to set enabled scenarios, channels, template text, and audience. Only the existing opt-in in-app recovery reminder is enabled initially. Newly enabled scenarios normally use newly collected events. A paused dispatcher retains pending events for up to 48 hours. Run `php artisan automation:collect` and `php artisan automation:dispatch` in staging to confirm the setup.
3. In **Communication preferences**, learners choose channel-specific permissions for Academy updates, learning reminders and marketing. Default quiet hours are 21:00–08:00 in their profile time zone, with UTC as fallback. Quiet delivery is deferred rather than sent early. The same hour for both values disables quiet hours. Existing account verification and recovery email continue through Laravel’s account-security flow. Newsletter consent alone grants no account automation permission.
4. Configure an HTTPS Make custom webhook URL on `hook.make.com` or `hook.<region>.make.com`, and independent random inbound and outbound secrets of at least 32 characters, in the hosting secret manager. Configure the matching secrets in Make. Set production `APP_URL` and the Academy web origin so callback and unsubscribe URLs reach the right host. Allow outbound HTTPS to your exact Make hook host on the deployed server. The current Cloud network does not allow a live Make test by default.
5. Start with synthetic verified users and a single scenario. Configure each provider in test mode and inspect **Events and delivery** for queued, waiting, claimed, sent, delivered, failed, and skipped records.

## Make router and provider receipts

Create a Make scenario starting with **Webhooks → Custom webhook**. Enable access to request headers and raw JSON (JSON pass-through), and use the exact request bytes for verification. Add an HMAC verification step before routing. Require the timestamp to be within 300 seconds of current time. Store secrets in protected Make connections or equivalent secret storage. Configure confidential data handling or execution logs so addresses and message bodies from claims are excluded from unrelated records and are accessible only to authorized automation operators.

| Operation | HMAC-SHA256 input | Signing key |
| --- | --- | --- |
| Laravel → Make webhook | `dispatch.<timestamp>.<exact raw JSON>` | `AUTOMATION_OUTBOUND_KEY` |
| Make → Laravel claim | `claim.<timestamp>.<exact raw JSON>` | `AUTOMATION_INBOUND_KEY` |
| Make → Laravel receipt | `receipt.<timestamp>.<exact raw JSON>` | `AUTOMATION_INBOUND_KEY` |

Both sides send decimal Unix seconds as `X-F5-Timestamp` and lowercase hexadecimal HMAC as `X-F5-Signature`. Use Make’s HMAC-capable code step or a trusted signing module and preserve the exact body used to calculate the signature in the HTTP module. Reject invalid signature or timestamp before calling any provider.

The webhook JSON contains `version`, `event_id`, `event`, `delivery_id`, `scenario`, `channel` and `attempt`. It omits personal data. Acknowledge valid webhooks promptly, then route by `scenario` and `channel`. Use a Make Data Store or equivalent to track execution by `delivery_id` and the latest attempt. Before any send, POST `{"delivery_id":"…","attempt":1}` to `/api/v1/automation/claim`. Continue only with `data.authorized` true. Claim checks consent, quiet hours, current scenario and content eligibility before releasing the minimum address and approved message for that channel. The claim succeeds once for an attempt. Pass the stable delivery ID to the provider as the idempotency or external reference wherever supported.

POST signed updates to `/api/v1/automation/receipt` using the same delivery ID and attempt plus `status`. Use `sent` for provider acceptance and `delivered` only for confirmed delivery. For definitive rejection use `failed`. For ambiguous provider timeouts use `unknown`. Configure Make error handling to avoid rerunning a provider send after claim. Reconcile ambiguous sends by delivery ID with the provider. A later confirmed receipt can resolve those failures. Transport failures before claim are retried with backoff up to five attempts. Accepted webhooks with no claim are retried after the claim window. Terminal failures known to be safe to resend can be queued from the admin failed view. Use the signed marketing email unsubscribe URL from claim as `List-Unsubscribe` with `List-Unsubscribe-Post: List-Unsubscribe=One-Click`. Add the communication preferences URL to the email body.

## Scenario recipes

Route each row below on the webhook’s `scenario` field. Choose the channel in Laravel, use the common signed claim step and map the result to the appropriate Make provider module. In-app messages use the approved Laravel template and a local delivery log.

| Scenario | Trigger and Make route | Recipient and message |
| --- | --- | --- |
| Student welcome | `student.verified` → `welcome` | Verified student, Academy updates opt-in. Send the dashboard welcome. `student.registered` is logged immediately. |
| Course enrollment | `course.enrolled` → `enrollment` | Student with current entitlement. Send access guidance. Verified purchases separately record `course.purchased`. |
| First lesson | `lesson.first_reminder` → `first_lesson` | Enrolled student who has yet to start after the configured delay. Recheck at claim. |
| Inactivity | `student.inactive` → `inactivity` | Use learning reminders consent. Deduplicate each inactivity spell and enforce the Phase 11 cooldown. On resumed activity, stop pending reminders and record `student.returned`. |
| Weekly progress | `student.weekly_progress` → `weekly_progress` | Active course access and learning reminders opt-in. Collect on local Monday and include previous-week lessons, quizzes and submissions. |
| Assignment deadline | `assignment.deadline_approaching` → `deadline` | Entitled student with no submitted work. Include the deadline in the learner’s time zone. Rescheduled and submitted tasks are rechecked before delivery. |
| Mentor escalation | `mentor.escalation_due` → `mentor_escalation` | Assigned eligible mentor, or opted-in mentors for unassigned requests. Link to the mentor inbox. Ticket text stays in Academy. |
| Course completion | `course.completed` → `course_completion` | Student who met the backend completion criteria. |
| Certificate | `certificate.issued` → `certificate` | Certificate owner. Suppress revoked certificates and send the student to their certificate list. |
| Career reel | `career.content.published` → `career_reel` | Marketing opt-in and still-published content with a reel record. |
| Project opportunity | `project.published` → `project_opportunity` | Marketing opt-in, published project, and matching verified skills. |
| Internship announcement | `internship.published` → `internship` | Marketing opt-in, live internship and application deadline. |
| Marketing campaign | `campaign.requested` → `marketing` | Admin confirms a campaign. Use its approved template and segment snapshot, live consent, and current permitted channels. |

The outbox also records `lesson.completed`, `assignment.submitted`, `assignment.reviewed`, `quiz.completed`, `project.selected`, and `project.completed`. These are available in the event log. Project and career actions in the automation center control status transitions of existing records. Record creation and full project management are outside this screen. Use the admin **Audience** count as an estimate of marketing consent in the chosen segment. Delivery also checks current membership, contact availability, quiet hours and scenario eligibility.

## Provider account configuration

- **Email** requires a sending account, verified domain, sender identity, and delivery callbacks where provided. Connect the provider’s webhook to a Make scenario that resolves the delivery ID and calls the signed receipt endpoint.
- **WhatsApp** requires an approved WhatsApp Business account and message template for each scenario. Map the approved template name in the router and configure its language and parameters with the provider. Provision verified phone numbers using the trusted `automation:bind-contact` console command and require separate channel consent in the application. Include provider-side opt-outs and mirror them through Academy preferences or the operator workflow.
- **Web push** requires an HTTPS site, compatible browser, VAPID public key in `AUTOMATION_WEB_PUSH_PUBLIC_KEY` and matching private key in the push relay. The preferences screen lets the user connect one browser per account. Parse the claim address as a JSON PushSubscription and send encrypted Web Push with a payload containing `title` and `body`. Keep the VAPID private key with the provider or relay. A browser connection and topic consent are separate.
- **Mobile push** reserves the same claim and receipt contract for a future mobile client. Bind a trusted provider subscriber ID once the app’s device enrollment is live.
- **In-app** uses Laravel’s notification table and is available without an external provider. Template messages are plain text.

Protect automation event, delivery and consent records under the Academy retention procedures. Provider delivery uncertainty is visible in the failed queue and needs provider-side reconciliation before sending again.
