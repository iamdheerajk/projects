# Commercial launch status

**Hold for hosting verification and deployment approval.** The Cloud workspace and local test databases are development systems. This release authorizes no live charge, deployment, DNS change or production migration.

## Host acceptance record

All items below await evidence from the actual cPanel account. Run infrastructure/hosting-audit.sh there as the account owner. The script reports CLI observations. Complete the remaining checks in cPanel and record date, hostname, plan, evidence and reviewer privately.

| Capability | Acceptance evidence |
|---|---|
| PHP and Composer | MultiPHP Manager and CLI both support PHP 8.3+ with required extensions. Run composer check-platform-reqs --no-dev against the release. Confirm Composer 2 or build locked vendor dependencies off-host. |
| MySQL | Query SELECT VERSION(), @@default_storage_engine, @@character_set_server, UTC_TIMESTAMP() on the assigned database. Confirm InnoDB, utf8mb4, least-privilege credentials and quotas. mysql --version identifies the client only. |
| SSL, domains, document root | AutoSSL active and renewing on both same-site HTTPS origins; provider domain mapping shows API root ends in backend/public, web root contains only the export. Check HTTP redirect and certificate chain. |
| Permissions | Owner-restricted environment file (0600 where the handler permits), owner-only runtime writes in storage and bootstrap/cache, no world-writable application paths. Confirm PHP handler ownership. |
| Cron and Node | Provider permits a one-minute cron and outbound HTTPS; record absolute CLI path and observe two scheduler runs in staging. Record Node availability for inventory; builds run off-host on Node 24. |
| Resources and backups | Obtain CPU, RAM, I/O, concurrency, disk, inode and cron limits, retention and restore rights from provider. Verify independent encrypted recovery and commercial-use terms. |

## Deployment checklist

1. Choose the existing static Next export plus Laravel API. This supports shared hosting without a persistent Node process. Keep FFmpeg on a separate machine. Obtain approval before uploading either staging or production releases.
2. Create separate staging and production databases, APP_KEY values, buckets, mail accounts, webhook endpoints and credentials. Use the corresponding backend and web environment examples. Store real values in private hosting configuration; preserve the application key across releases. Configure exact frontend origin in CORS, HTTPS-only secure session cookies, same-site app/API hosts and APP_DEBUG=false. Restrict SMTP to test recipients during rehearsal.
3. Build a versioned private Laravel release with composer install --no-dev --prefer-dist --optimize-autoloader. Link persistent private storage and environment configuration outside the web root. Configure logging rotation and restrict access to logs. Confirm the writable paths, database connectivity and TLS from the actual runtime.
4. Take a restore-tested snapshot. Check php artisan migrate:status and review pending schema changes. Under the approved window run php artisan migrate --force, config:cache and route:cache. Configure one cron entry per environment: every minute run the absolute PHP and artisan paths with schedule:run. Monitor commerce reconciliation, automation and career publication.
5. Build web with npm ci and npm run build using the correct site/API origins and COURSE_API_REQUIRED=true. Keep staging unindexed and access-restricted. Atomically switch the static export and API release after validation. Only backend/public is web-accessible. Keep previous releases and hashed web assets available during cutover.
6. Configure private R2 storage, signed edge delivery, permitted upload origins and off-host processing. Configure Make callback signing keys and consent controls. Leave Razorpay disabled or in test mode during rehearsal. Require separate approval for live credentials and live financial activity. See video-pipeline/README.md, docs/commerce.md and docs/automation.md.
7. Validate health, catalogue, login/CSRF, recovery email, entitled playback, mobile token revocation, backup restore and synthetic checkout. Record release SHA and actual host evidence. Staging → staff-only testing → consented small student pilot → phased enrollment. Pause expansion on inconsistent access, payment mismatches, data exposure, elevated error rates or repeated playback failures.

## Operations and incident response

Proposed starting schedule: nightly encrypted MySQL consistent snapshot plus private application files, daily copy to independent restricted storage, 30 daily and 12 monthly recovery points subject to the approved retention policy. Preserve deployment manifests, keys in a separate vault and R2 source media/version history. Monitor last successful backup daily. Run a monthly isolated restore. Initial planning targets are 24-hour recovery point and 4-hour recovery time; measure and approve before launch.

Restore into a new private database and file tree. Disable outbound mail, Make and payments; restore the matching release and keys. Verify migration version, table counts, representative private files, course access, progress and certificates. Reconcile payment and webhook records against provider evidence before reopening writes. Record duration, discrepancies and recovery point; destroy drill copies according to retention policy.

Monitor independent HTTPS probes, API 5xx and latency, scheduler freshness, failed deliveries, payment reconciliation, storage growth and playback failures. Route alerts to the on-call owner and test acknowledgement. Monitor cPanel quotas and R2 storage, operation counts, edge traffic and worker costs weekly; set provider budget alerts at 50%, 80% and 100% of the approved monthly budget. Redact passwords, bearer tokens, signed playback URLs and provider credentials from monitoring.

During incidents, record timestamps and impacted releases, preserve restricted logs, suspend affected jobs/integrations and put Laravel into maintenance with artisan down. Serve a maintenance page at the static origin as well. For code-only rollback switch both release pointers, restore matching configuration caches and smoke-test before artisan up. For incompatible migrations prefer a forward repair; restoring an earlier snapshot after writes requires explicit approval and reconciliation of intervening activity. Rotate exposed credentials and revoke affected tokens, notify the incident owner, document impact and review reopening criteria.

## Outstanding launch evidence

No actual hosting account measurements, live configuration, staged restore, external delivery receipt, store billing approval, physical Flutter device validation or pilot outcomes have been verified. Phase 18's hosted capacity, dependency advisory and accessibility follow-ups remain open. Assign owners and collect evidence before commercial sign-off.
