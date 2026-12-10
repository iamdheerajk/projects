# cPanel hosting compatibility

Phase 0 uses a static web export with a separate Laravel API. An external build machine runs Node.js 24 and uploads `web/out/` to the frontend document root. The API runs on PHP under a separate HTTPS subdomain. Hosting provider capabilities are pending confirmation.

| Verify with hosting provider | Why it matters |
| --- | --- |
| Apache or compatible static hosting with directory index support | Serve the export at the web domain root. Publish its `404.html` as the site's error page. |
| PHP 8.3+ in both web and CLI, with compatible Laravel extensions and PDO MySQL | Laravel runs under PHP-FPM or the host's supported PHP handler. CLI access runs Artisan commands with the same PHP version. |
| An API subdomain whose document root can point at `backend/public` | Keeps environment files, application source and logs outside the document root. Confirm Laravel's supplied `.htaccess` rewrite rules or the web server equivalent are honored. |
| MySQL server version, InnoDB, utf8mb4, quota, backups and restore | Create separate databases and scoped users for staging and production. Check the host's cPanel database-name prefixes when configuring Laravel. |
| SSH, Composer 2 and archive upload | Run Composer on-host or build compatible locked dependencies off-host and ship `vendor/` with the API. Verify the target PHP platform before release. |
| Writable `storage/` and `bootstrap/cache/`, HTTPS and application logs | Laravel needs writable runtime directories. Both origins need certificates. Confirm log retention and access. |
| Cron, long-running worker support, limits and external storage | Record capabilities for future scheduling, jobs and video processing. Phase 0 uses synchronous jobs and needs no worker or scheduler. |

Static export supports build-time rendering and browser API calls. Next.js runtime middleware or proxy, request-time SSR, Server Actions, dynamic API handlers and built-in image optimization would require a different deployment strategy. Keep the web export static until equivalent hosting support is confirmed.

## Release sequence

1. Prepare the target Laravel `.env` with the real API URL, frontend CORS origin, database credentials and a persistent key. Keep debug off.
2. Install locked backend dependencies with `composer install --no-dev --optimize-autoloader --no-interaction` on a compatible PHP platform. Run `composer check-platform-reqs --no-dev` on the deployment host where CLI access is available.
3. Point the API subdomain at `backend/public`. Back up the target database before applying migrations with `php artisan migrate --force`. Refresh configuration and route caches with `php artisan config:cache` and `php artisan route:cache`.
4. Seed the initial course catalogue with `php artisan db:seed --class=PublicCourseSeeder --force` if needed. Build with the deployed API origin in `NEXT_PUBLIC_API_BASE_URL` and the frontend origin in `NEXT_PUBLIC_SITE_URL`. Set `SITE_INDEXABLE=false` for staging. Publish the contents of `web/out/` to the frontend root.
5. Verify the health response, database migration status and **API connected** on the deployed web domain’s `/admin/` page. Apply the process in staging before releasing to production.

## Adaptive video

cPanel hosts the static frontend and Laravel authorization API. R2 stores the
media, the Cloudflare Worker delivers authorized HLS, and a workstation or
dedicated server runs FFmpeg. Keep `VIDEO_WORKER_ENABLED=false` on cPanel and
configure the same-site frontend and API, browser upload CORS, and playback
hostname as described in the [video operating guide](../video-pipeline/README.md).

## Razorpay checkout

The static web export opens Razorpay Standard Checkout. Laravel creates and
reconciles orders and receives the signed HTTPS webhook. Configure secrets,
outbound HTTPS and the Laravel scheduler using the [commerce guide](../docs/commerce.md).
