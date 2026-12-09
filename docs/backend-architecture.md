# Central backend

Laravel owns writes. Next.js and future mobile apps use the same versioned HTTP API. The [ERD](database-erd.md) shows the migration groups and physical relationships. The [OpenAPI document](openapi.json) describes the active API.

## Migration and activation

Identity and shared skills migrate first, followed by learning, commerce, assessment, engagement, projects, career, communication, professional development, and administration. Migrations are additive to Phase 2. The website keeps its existing catalogue projection and registration and session flow. Publishing into the normalized course API is a separate editorial operation.

MySQL and MariaDB connections specify InnoDB, utf8mb4, and UTC. Monetary amounts use DECIMAL(14,2), with currency on the commercial aggregate. Amount comparisons use integer minor units for two-decimal currencies. A build or deployment that adds currencies with different precision must define their scale before accepting transactions.

Existing Laravel sessions and password-reset tokens keep their framework schema and configured storage driver. Sanctum tokens are scoped, hashed at rest, expire after 30 days, are returned once, and can be revoked individually. Mobile clients should keep tokens in OS-backed credential storage. The web account API continues to use cookies and CSRF.

The new public catalogue is paginated and filters by publication state and time. Profile reads require the token ability and ownership. Validation returns the established JSON error envelope. Clients should handle 401 for expired or revoked credentials, 403 for policy denials, 422 for validation and 429 for rate limits.

Commerce and entitlement services are internal. Capture and refund operations replay by provider reference or payment refund reference. Rows are locked inside transactions, amount mismatches and over-refunds are rejected, and conflicting provider references cannot create duplicate rows. Provider signature verification, provider calls, coupon redemption rules and reconciliation belong to the checkout implementation. Do not call the ledger on unverified provider input. Entitlement changes update state and append history in the same transaction. The operation key binds status, recipient, course, expiry, reason and actor.

Assessment grading, progress writes, project payouts, career publishing, outbound webhooks, notifications, and administration endpoints remain inactive. Before exposing writes, policies and domain services must enforce cross-aggregate rules such as lesson membership in an enrollment's course and question/option membership in an attempt. The schema uses foreign keys to preserve the referenced records and unique constraints for enrollment, membership, ordering and retry identifiers. Audit and financial records use restrictive deletion where required. No deletion cascade from a user is used for commercial history.

## Development

Run `php artisan migrate` against a development database, then optionally run `php artisan db:seed --class=PhaseThreeSeeder`. The seeder is restricted to local and testing environments. It creates synthetic vocabulary and a sample course without creating user credentials. Run `composer test` for the SQLite suite. To exercise InnoDB and server-side constraints, pass `DB_CONNECTION=mysql` and credentials for a dedicated disposable test database before running the same suite. The tests write synthetic fixtures and reset data inside their transaction boundary.

## Retention policy

| Data | Retention and handling |
| --- | --- |
| Sessions and expired mobile tokens | Use the configured session lifetime. Run Sanctum's `sanctum:prune-expired` with a 24-hour grace period through the deployment scheduler. |
| Routine logs, delivery attempts and raw automation payloads | Review after 30 days. Redact payloads that are no longer needed and retain minimal outcome metadata. |
| Stale leads and closed support tickets | Review after 12 months for deletion or de-identification, subject to active requests and legal holds. |
| Account and learner activity | Apply the account deletion process and remove unnecessary personal data while preserving legally required records. |
| Payment, refund, consent and entitlement history | Retain according to the deployment jurisdiction and business requirements. Keep financial and entitlement audit records outside routine pruning. |

Pruning and archival schedules require deployment configuration. Restrictive foreign keys require dependent records to be anonymized or handled in dependency order. Confirm retention requirements and legal holds before enabling any purge job.
