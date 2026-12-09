# Public website

## Pages and content

The static public site includes the home page, searchable catalogue, individual course pages, learning paths, project opportunities, career development, F5 Academy and F5 Coders pages, workshops and internships, contact, FAQ, registration, sign-in, and the privacy, terms, and refund pages. Account pages establish a learner session and open the existing student dashboard. Instructor and admin layouts remain design examples.

Course content comes from the published Laravel catalogue at build time. The initial course outlines are in [courses.json](../backend/resources/marketing/courses.json). After migrations, import them with `php artisan db:seed --class=PublicCourseSeeder`. The seeder inserts missing courses and preserves existing course records and publication settings. Publish updates in the database and rebuild the web export. The API honours an empty published catalogue.

Build from the full checkout so the frontend can access the bundled course snapshot. If the catalogue request fails or returns invalid data, the build uses that snapshot. Set `COURSE_API_BASE_URL` if the build machine reaches the API through a different URL than the browser. For a release, verify the API and the exported catalogue together. Static pages only change when the site is rebuilt and redeployed. For immediate editorial changes, build with a clean Next.js fetch cache or wait for its one-minute reuse window.

Set `NEXT_PUBLIC_SITE_URL` to the real public site origin before building production. This value controls canonical URLs, social preview URLs, structured data, and sitemap locators. Set `SITE_INDEXABLE=false` in staging. Without a site origin, the export defaults to noindex and blocks crawler access.

## Contact, course interest, and subscriptions

Laravel stores accepted contact and course-interest submissions in `public_enquiries` and newsletter requests in `newsletter_subscriptions`. Newsletter sign-up requires consent and deduplicates addresses. A site operator will need to monitor these records and configure email delivery, mailing-list management, and unsubscribe processing before sending campaigns. The contact form offers a privacy and billing topic for requests.

Account routes use Laravel's session cookie and a CSRF token. Set `NEXT_PUBLIC_API_BASE_URL` to the API origin, and add the exact frontend origin to Laravel's `CORS_ALLOWED_ORIGINS`. For production, use HTTPS origins under the same site, such as `academy.example.com` and `api.example.com`, with a secure, HTTP-only, SameSite=Lax session cookie. For local testing use the same hostname on both ports. Each deployment needs its own Laravel application key and database.

## Attribution and referrals

Add `utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, `utm_content`, or `utm_id` to a public URL. Add `ref` for a referral identifier of up to 64 letters, digits, underscores, or hyphens. The site retains the first landing path in session storage and the most recent tagged campaign. Marketing submissions carry the attribution to Laravel. Sharing a course uses its clean URL.

The frontend dispatches `f5:conversion` with a typed event, optional placement or course slug, and attribution. It also pushes the event to `window.dataLayer` when the host already provides one. The site does not ship a third-party tracker. Event names include `explore_courses`, `course_view`, `course_interest_submitted`, `newsletter_subscribed`, `contact_submitted`, `registration_completed`, and `course_shared`. Submission events fire only after the API accepts the request. Do not put personal data in campaign parameters.

## Publication content

The workshop and project photos illustrate the experience. Replace the instructor approach and student story placeholders with verified profiles and learner stories after obtaining permission. The supplied policy copy describes the current website and its payment limitations. The operator should review it against the actual business terms before publication.
