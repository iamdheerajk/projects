# Authentication and onboarding

The static Next.js website uses Laravel's first-party session cookie and a CSRF token on authenticated writes. Mobile clients use hashed, revocable Sanctum bearer tokens from `POST /api/v1/auth/tokens`. The server issues tokens only to verified accounts and restricts the initial scope to profile reads. Mobile apps should keep tokens in OS-backed secure storage. The website stores neither session credentials nor recovery tokens in local storage.

## Roles and permissions

| Role | Own profile and security | Student workspace and onboarding | Instructor portal | Admin portal | Mentor, project manager or provider capability | Assign roles |
| --- | --- | --- | --- | --- | --- | --- |
| Super Admin | Yes | Yes | Yes | Yes | All three | Trusted server console |
| Admin | Yes | With a separate Student role | With Instructor | Yes | With the relevant role | Trusted server console |
| Instructor | Yes | With Student | Yes | With Admin | With the relevant role | Trusted server console |
| Mentor | Yes | With Student | With Instructor | With Admin | `portal.mentor` | Trusted server console |
| Student | Yes | Yes | With Instructor | With Admin | With the relevant role | Trusted server console |
| Project Manager | Yes | With Student | With Instructor | With Admin | `portal.projects` | Trusted server console |
| Client or Project Provider | Yes | With Student | With Instructor | With Admin | `portal.provider` | Trusted server console |

“Trusted server console” is an operational boundary and conveys zero end-user API permissions. Provision existing verified accounts using `php artisan academy:grant-role <email> <role>` from that console. There is no built-in privileged account. Self-registration assigns Student. The migration assigns Student to existing accounts without role assignments and maps active Phase 3 `learner` assignments to Student. Permission checks combine active role grants and enforce verified email. Role changes are audited without collecting passwords or tokens.

The portal entry checks use Laravel Gates. Mobile profile reads use an owner-only policy. Website settings and onboarding derive user identity from the session and ignore caller-supplied owner IDs. Static page guards provide navigation feedback. Keep private records and administrative writes behind explicit server-side permissions when implementing those workflows. Mentor, project and provider capability keys are reserved for later UI. The Phase 2 public sample lesson stays available.

## Verification, recovery, and sessions

Registration sends Laravel's expiring signed email verification link. Unverified users can sign in and resend verification. Verify-host and reset-host configuration must match the public deployment. The password broker returns a neutral acknowledgement to recovery requests whether or not the account exists. A valid reset changes the credential epoch, invalidates previous browser access, revokes mobile tokens and consumes the reset link. Browser sign-in rotates the session and CSRF token.

Set `SESSION_DRIVER=database` to enable the active browser list and other-browser sign-out. Session identifiers stay on the server. Forgot/reset endpoints require proof of possession from the broker and need no browser session. Login, verification, recovery and protected reads are rate-limited. Account security events store event metadata and account references only.

Set Laravel `APP_URL` to the API origin and `ACADEMY_WEB_URL` to the frontend origin. Use HTTPS and the same registrable site for frontend and API, exact CORS origins, an HTTP-only secure SameSite=Lax session cookie, and a private application key. For local browser testing, use the same hostname on both ports. Configure a real mail relay before sending verification and recovery mail to users. Use Laravel's array mailer or notification fakes for tests. Google sign-in is optional and no provider is registered.

## Onboarding

Interests, career goal, skill level, schedule and daily learning minutes are optional. Saving empty preferences explicitly skips onboarding. Preferences can be edited later. Profile setup uses a display name and timezone. Onboarding and profile writes require a verified session. Reset credentials and verification details are never included in analytics events.

See the [OpenAPI specification](openapi.json) for the active routes.
