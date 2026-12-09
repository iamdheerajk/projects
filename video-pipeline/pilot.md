# Phase 7 video pilot

Three synthetic 15-minute videos at 12 fps with AAC audio were encoded on the Cloud workstation with FFmpeg 7.1.5, the `veryfast` preset and two encoder threads per job. Times are elapsed encode and local write times from concurrent runs. They exclude source generation, direct upload and cloud synchronization.

| Source | HLS renditions | Source bytes | HLS output bytes | Encode time | Output objects |
| --- | --- | ---: | ---: | ---: | ---: |
| 480×270 | 270p | 50,931,033 | 51,949,737 | 58.0 s | 228 |
| 854×480 | 360p, 480p | 81,299,105 | 169,524,214 | 94.0 s | 454 |
| 1280×720 | 360p, 480p, 720p | 131,915,774 | 322,912,923 | 132.7 s | 680 |
| **Total** | | **264,145,912** | **544,386,874** | | **1,362** |

FFmpeg decoded every full-length rendition without errors. The 1080p ladder and caption extraction also passed on a separate two-second HD fixture. The app and Worker ran locally. The admin browser sent its PUT to an S3 emulator, where upload, retry and cancellation were verified. Laravel processed two uploaded files and published their results to the emulator. Playback used the production web export, real Laravel authorization and the Cloudflare Worker running on local workerd with emulated private R2.

## Browser playback

The browser ran each 15-minute fixture for about 24 seconds, changed speed, then sought to 14:58 and played through the end. Network conditions were emulated with Chromium DevTools. Startup is measured from the play request to the first playing event. Requests in the table are successful edge media responses during the initial 24-second viewing window, before the seek and authorization probes.

| Client | Network profile | Startup | Buffering ratio | Failed media responses | Edge requests |
| --- | --- | ---: | ---: | ---: | ---: |
| Desktop Chromium, 270p source | Local broadband | 61 ms | 0% | 0 | 12 |
| Mobile Chromium viewport, 480p source | 650 kbps / 260 ms | 4,396 ms | 0% | 0 | 12 |
| Mobile Chromium viewport, 720p source | 1.25 Mbps / 130 ms | 2,049 ms | 0% | 0 | 12 |

All three completed the late seek, returned HTTP 206 with the correct byte count for an authorized Range request, and denied the same segment with an invalid grant. The mobile browser measurements used an earlier encode with a two-pixel difference in one rung per source from the final encoding table. No physical mobile browser or network was involved. A separate local broadband run forced the HLS.js fallback on the 720p fixture and measured 348 ms startup, zero buffering, and 19 media requests over 24 seconds. Manual 360p, 480p and 720p controls were available. HLS.js recovered from a deliberately interrupted segment request, and reloading the lesson restored a saved position at 70 seconds.

## Request and storage costs

No billable cloud requests were run. If retained for a month, the fixtures would occupy approximately 0.809 GB including originals. A first ingest would write 1,365 objects including three originals. The initial source HEADs and worker GETs add six read operations in the absence of retries. A full cold-cache viewing of one fixture at a single quality takes about 228 reads, comprising 225 segments, two playlists and one poster. Quality switches, seeks and retries change that count. Each edge request also invokes the Worker, even when an object is cached.

For an illustrative estimate, at USD 0.015 per GB-month, USD 4.50 per million Class A requests and USD 0.36 per million Class B requests, storage would cost about USD 0.012/month, first-ingest writes about USD 0.0061, and the 228 cold reads about USD 0.000082. This estimate excludes Workers pricing, free allowances, taxes and billing rounding. Check the current account rates and compare against a real R2 usage export. [Cloudflare R2 pricing](https://developers.cloudflare.com/r2/pricing/)

## Production metrics query

Use the following with the MySQL session time zone set to UTC. Failure counts are terminal error samples. They do not include errors that prevented the browser from reaching Laravel.

```sql
SELECT video_asset_id,
       COUNT(*) AS samples,
       ROUND(AVG(startup_ms)) AS mean_startup_ms,
       ROUND(100 * SUM(buffering_ms) /
             NULLIF(SUM(played_ms) + SUM(buffering_ms), 0), 2) AS buffering_percent,
       SUM(failed) AS terminal_errors
FROM video_playback_samples
WHERE created_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY
GROUP BY video_asset_id;
```

## Live pilot still required

This environment has no R2 credentials, live edge domain, or connected physical Android and iOS devices. The local run cannot measure native iPhone HLS, cellular last-mile behavior, real Cloudflare cache hit rates or cloud request charges. The live pilot should use the same fixtures over the deployed HTTPS origins, then record actual storage and billable operations in the Cloudflare account.
