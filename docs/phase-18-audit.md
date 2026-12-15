# Phase 18 audit

**Decision:** keep production sign-off open. This audit exercised the merged Phase 17 application with synthetic data. Hosted capacity, provider delivery, physical-device playback, assistive technology and production backup controls still need evidence.

## Test results and coverage

| Executed check | Result and boundary |
|---|---|
| Laravel feature, unit and API tests | 58 tests, 936 assertions each on SQLite and MariaDB. Includes registration, recovery, roles, private records, course authoring and discovery, learning progress, assessments, commerce, automation, project management, engagement, career, identity, community, support and business reporting. |
| Release build | Seeded Laravel catalogue required during Next.js static export. TypeScript, ESLint, Prettier, three frontend tests and Laravel Pint passed. HTTP smoke check passed for the homepage, logo, API health and allowed CORS origin. |
| Public browser journeys | Chromium opened 16 public routes at 390px and 1366px. Checked response status, heading visibility and horizontal overflow. Used the keyboard to open a FAQ disclosure and toggled the theme in both directions. |
| Signed-in browser journeys | Synthetic student, admin, instructor, mentor and project manager signed in through the login form. Checked 14, 12, 3, 1 and 1 workspace routes respectively for successful navigation, headings, client exceptions and failing API responses. These are navigation checks. Transactional writes and negative authorization paths were exercised primarily through Laravel tests. |
| Media | Two FFmpeg integration tests used generated video to check renditions, no upscaling, poster and captions. One edge test checked authorization before storage/cache access. No live R2 delivery or real-mobile-network playback claim. |
| Accessibility | Axe WCAG A/AA rules through 2.2 found zero violations on home, courses, FAQ and login at both viewport widths in the tested light theme. Browser component checks covered keyboard operation and the theme control. Dark-theme contrast throughout the product, human screen-reader testing and caption accuracy remain open. |
| Backup rehearsal | Copied the isolated synthetic SQLite database to a mode-0600 temporary snapshot and read it back. Integrity check passed and course counts matched. Actual cPanel backup permissions, encryption, retention, offsite storage and restore time are unverified. |

## Security review

- **Access control and IDOR.** Negative tests cover another learner’s notes, assignment files, notifications, project workspace and playback grants. Added an exact-response test for a learner with no certificates while another account owns one. It checks private cache headers and denial of the admin enquiry API. Registration ignores client-supplied roles. This is evidence for the exercised boundaries, not a blanket assertion about every endpoint.
- **Sessions, CSRF and rate limits.** Login and registration rotate the session; logout invalidates it. A local HTTP login POST without CSRF returned 419. Reviewed the secure production cookie template, HttpOnly default, SameSite configuration and login throttle (six requests/minute). Deployment HTTPS, effective cookies and hosting proxy configuration require staging verification.
- **SQL and XSS.** Reviewed report queries, query-builder bindings, rendered marketing content and JSON-LD escaping. The reviewed JSON-LD sink escapes less-than characters before embedding structured data. No exploit or live intrusion testing was performed.
- **Payments and webhooks.** Five commerce tests exercised order identity, amount, currency, capture, refunds, retries, reconciliation and duplicate events. Automation tests covered signature rules, consent and repeated delivery handling. Added a money-conversion unit test for exact cents and rejection of excessive precision. Provider responses were simulated.
- **Uploads and media access.** Assignment tests cover private downloads and file validation. Video tests cover upload metadata, authorized grants and idempotent metrics. The local edge test covers segment authorization. Bucket ACLs and deployed edge caching remain unverified.
- **Credentials and dependencies.** Gitleaks scanned 17 reachable commits without findings; no tracked live environment file or common key/database dump filename was found. npm reported zero production advisories. Composer could not retrieve the advisory feed (HTTP 403), including on retry. PHP dependency advisory status remains unknown. The Composer runner also reported that its own version is outdated.

## Performance

Single-machine lab measurements used the static release export, headless Chromium and a local PHP development server backed by a small SQLite fixture. These timings describe this environment only.

| Measurement | 390px | 1366px |
|---|---:|---:|
| Homepage largest contentful paint | 268 ms | 168 ms |
| Cumulative layout shift | 0 | 0.019 |
| Interaction to next paint | 32 ms | 40 ms |

One homepage run per viewport, with two theme interactions and no network throttling. These are lab samples, not field p75 Core Web Vitals.

| Local API endpoint | Requests | Median | p95 |
|---|---:|---:|---:|
| Health | 25 serial | 83.5 ms | 122.8 ms |
| Published catalogue | 25 serial | 97.4 ms | 115.7 ms |

The export occupied 9.4 MB on disk. Large optional chunks warrant mobile-network measurement; PDF generation/fonts and HLS are dynamically imported. The four primary WebP assets ranged from 11,600 to 70,718 bytes. Private API responses should retain their no-store behavior.

## Defects and remaining risks

| Item | Disposition |
|---|---|
| Mentor workspace issued one course query per assigned learner | Fixed by fetching courses for all assigned learner IDs in one query and grouping by owner. Mentor authorization tests passed. The list still needs testing with a large roster. |
| Community page nested a main landmark inside the workspace main | Fixed the nested element and added a signed-in browser assertion for a single main landmark. |
| Hosted load and database capacity | Pending. Only example staging domains are configured and the hosting request/concurrency budget is unknown. No hosted load was generated. Check high-cardinality report plans, index usage, pagination and p95 latency against realistic staging data before setting capacity targets. |
| Full workflow and accessibility coverage | No exhaustive browser run of every mutation, cross-browser/physical-device matrix, manual screen-reader audit or WCAG conformance certification. |
| External integrations and recovery | Live mail, Razorpay, Make, R2, production secrets and a hosted restore drill remain outside the verified results. |

## Reproducing browser checks

Build and serve the web export against an isolated Laravel fixture. From web, run node scripts/qa-browser.mjs with WEB_ORIGIN and CHROMIUM_PATH set to the local export and Chromium binary. For node scripts/qa-roles.mjs create verified synthetic accounts for student, admin, instructor, mentor and project-manager, each with the matching role and address ROLE@audit.example.test. Supply their shared disposable password through QA_PASSWORD. The browser scripts require the web development dependencies.
