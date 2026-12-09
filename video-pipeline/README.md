# Private adaptive video

F5 Academy uses a private R2 bucket for originals and HLS output. Admin browsers send source files to R2 with a short-lived, size- and type-bound PUT URL. Laravel verifies the uploaded object and coordinates processing through the database. An isolated worker encodes the media and uploads immutable HLS objects. A Cloudflare Worker checks a Laravel playback grant before returning each playlist, segment, poster or caption, including cache hits.

## Deployment

1. Create a dedicated R2 Standard bucket for each environment. Leave the public development URL and R2 public custom domains disabled. Apply [the upload CORS policy](../infrastructure/video-edge/r2-cors.json) with the exact web origin for that environment. Use a bucket-scoped R2 S3 key on Laravel and on the processing host. Rotate and store both copies in their respective secret stores.
2. Copy the `VIDEO_*` settings from the Laravel environment template. Use the account's R2 S3 API endpoint and private bucket name. Set `VIDEO_EDGE_URL` to the HTTPS playback hostname, and generate a random signing key with `openssl rand -hex 32`. Keep `VIDEO_WORKER_ENABLED=false` on cPanel. Deploy the migration with `php artisan migrate --force` and refresh Laravel's config cache.
3. Set the edge Worker name, playback domain, bucket binding and `ALLOWED_ORIGINS` per environment in [the Wrangler configuration](../infrastructure/video-edge/wrangler.toml). From that directory run `npx wrangler secret put VIDEO_SIGNING_KEY` and set the same value as in Laravel, then run `npx wrangler deploy`. Keep the Worker hostname separate from the R2 S3 API hostname. Configure reverse proxies and error monitoring to omit URLs or redact the grant path and R2 query strings. Use TLS and do not log PHP SDK requests at debug level in production.
4. On a dedicated Linux host or workstation, check out the same application version including `video-pipeline/`. Install the Laravel Composer dependencies, PHP with the production database driver, Python 3.10+, FFmpeg and FFprobe with libx264 and AAC. Connect the worker to the database using a private network, SSH tunnel or restricted TLS connection. The worker needs read/update access to `video_assets`, cleanup table access, and delete access to old playback samples. Use a private scratch directory with space for the source and all renditions. Set `VIDEO_WORKER_ENABLED=true` and `VIDEO_WORKER_SCRATCH` only on this host.
5. Run `php artisan video:work` on demand, or schedule it once per minute under a service account. A local `flock -n` lock or single systemd service prevents excess encoders on one host. Database claims prevent two workers from owning the same asset. Use a supervised process group so a shutdown also stops FFmpeg. Isolate untrusted media decoding under an unprivileged user with CPU, memory, disk and process limits. Keep FFmpeg patched. The worker performs bounded maintenance even when the queue is empty. Use `php artisan video:work --maintenance-only` to schedule that independently.
6. Deploy the static web build and Laravel API on same-site HTTPS hosts for the existing authenticated sessions. If the site sets a Content Security Policy, allow the R2 S3 endpoint and playback edge in `connect-src`, the playback edge in `media-src` and `img-src`, and `blob:` in `media-src` and `worker-src` for HLS.js. Smoke-test with a staff account and an entitled and unentitled synthetic student before assigning an asset to a published lesson.

## Ingest and recovery

Open **Admin → Operations → Video assets**. Select MP4, MOV or WebM and upload. The default limit is 1 GiB, configurable up to 4 GB. The browser uses one direct PUT, displays progress, retries the transfer from byte zero when interrupted, and supports cancellation by confirmation. The URL expires in 45 minutes. If only finalization failed, retrying in the same form repeats finalization without sending the file again. If the authorization window expired, discard and begin a new upload. The R2 URL contains a SigV4 credential identifier and scoped signature. The signing key and R2 secret never enter browser bundles or API response bodies.

| State | Action |
| --- | --- |
| Awaiting upload | Complete the direct transfer or cancel it. |
| Uploaded | Object size, media type and ETag are recorded. |
| Queued | The processing worker can claim the job. |
| Processing | The worker downloads the exact ETag, probes the container and publishes a private attempt prefix. |
| Ready | Preview the asset or select it in the course editor. |
| Failed | Check the worker log for the asset ID and phase. Retry from the asset list, up to five processing attempts in total. Upload a corrected source if the original is invalid. |
| Cancelled | Maintenance removes the abandoned original after the upload window and two-hour grace period. |

The browser's metadata is preliminary. FFprobe validates the actual container, duration and stream before encoding. FFmpeg emits H.264 Main, AAC-LC where audio exists and VOD HLS with four-second MPEG-TS segments. Available 360p, 480p, 720p and 1080p rungs depend on the source. Dimensions preserve aspect ratio and stay at or below the source. The tool generates a JPEG poster, per-variant playlists and bitrate metadata, plus a WebVTT track from the first supported embedded text subtitle. Prepare captions as a text track in the source video. Bitmap subtitles and separately uploaded sidecars are outside this workflow.

The worker writes each attempt to a new prefix and only marks an asset ready after publishing every object. The database stores cleanup tasks for failed and interrupted attempts. Leases expire after six hours, with an extra hour before a stalled attempt's output becomes eligible for cleanup. A normal failed attempt can be cleaned sooner. After a forced process kill, remove abandoned local scratch directories when no worker is using them. Originals for ready and failed assets remain available for re-encoding. Apply a separate archival or deletion policy to detached assets after checking both lesson and reel references.

To encode locally without Laravel or R2, use a new output directory:

```sh
python3 video-pipeline/encode.py ./source.mp4 /path/to/new-output --mime video/mp4
```

## Playback and delivery

Laravel checks that the lesson belongs to a published course and that the learner has both an eligible enrollment and a valid course entitlement. Staff previews use existing admin or course-editor policies. The edge grant is a bearer URL scoped to one immutable output prefix and expires within 30 minutes. New grants require a fresh authorization check. A grant already issued may remain usable until expiry after a role or entitlement changes. Rotate the shared grant key on both systems if all outstanding grants must be invalidated.

The Worker accepts a small set of relative media filenames, performs authorization before any cache lookup, and serves appropriate content types and single byte ranges. Cache API keys are based on immutable object paths and omit the grant. Successful complete objects may be stored internally at the serving point of presence for 24 hours. Requests to the public response use `private, no-store`; Range and HEAD bypass that internal object cache. Do not configure a separate public cache rule for the playback hostname. Browser CORS is restricted to approved origins, while native clients may omit Origin. Grants and private delivery limit access, and an authorized viewer can still capture playback.

The web player uses native HLS when available and otherwise loads HLS.js on demand. It has adaptive playback, manual quality when HLS.js has multiple rungs, captions, speed, seek, fullscreen where supported, a buffering indicator and bounded network recovery. The player refreshes expiring grants while open and restores position and playback state. The existing **Save and pause** study action stores the resume point in Laravel. Existing local assets remain playable during migration. On a configured R2 deployment, the legacy PHP upload route is disabled.

## Measurement and operations

Player samples record play-to-first-playing time, time spent playing, post-start buffering and terminal errors. They are best-effort client measurements, exclude seeking from buffering, and can be lost on abrupt tab closure. The database retains anonymous samples linked to video assets for 30 days. Use the 30-day query in [the pilot report](pilot.md) to compute startup, buffering ratio and failure counts. When sampling production traffic, restrict database access to authorized operators.

The Worker can emit `video_object` result and type records with `VIDEO_REQUEST_LOG=true`. Count `r2_get` and `r2_head` as Class B requests, `hit` as a Worker cache hit, and reconcile with R2 operations and Workers invocations from Cloudflare billing. Record client network conditions, duration viewed, startup, buffering, failures, source bytes, output bytes and encode time. Enable request logging for a limited measurement window. Consult [R2 pricing](https://developers.cloudflare.com/r2/pricing/) and [Workers pricing](https://developers.cloudflare.com/workers/platform/pricing/) for the active plan and free allowances.

Run the Laravel and frontend suites, `node --test infrastructure/video-edge/worker.test.mjs`, and a pilot at the real HTTPS origin on desktop Chromium, a physical Android browser and iPhone Safari. Test broadband and cellular, include a throttled start, and seek late in the video. Check that unsigned, expired and wrong-asset segment requests receive no media bytes even immediately after a valid cache hit. See [the local pilot](pilot.md) for measured baselines.
