# Architecture

```text
Browser (Next.js static export) ─┐
Future Flutter client ────────────┴─ HTTPS /api/v1 ─ Laravel ─ MySQL
```

Laravel owns validation, authorization, transactions and business rules. MySQL is the system of record. Next.js renders the web experience and fetches the API from the browser. A future Flutter client will live outside `web/` and consume the same contracts.

## Repository layout

| Path | Responsibility |
| --- | --- |
| `web/` | Next.js, TypeScript and Tailwind. `src/app` owns routes and error boundaries. `src/components/layouts` holds shared layout. `src/features/<feature>` groups components, hooks, API services and types. Add stores and utilities alongside their owning feature when needed. |
| `backend/` | Laravel application. `routes/api.php` registers versioned routes. `app/Http/Controllers/Api/V1` owns request orchestration. Place form requests and API resources in `app/Http/Requests` and `app/Http/Resources`. Place business use cases in `app/Services`, data models in `app/Models`, authorization in `app/Policies` and asynchronous work in `app/Events`, `app/Listeners` and `app/Jobs`. |
| `infrastructure/` | Hosting compatibility and release procedures. |
| `video-pipeline/` | Reserved for a future independent video pipeline. |
| `docs/` and `tests/` | Project documentation and cross-application smoke checks. Unit and feature tests live with each application. |

## API behavior

`GET /api/v1/health` responds with HTTP 200 and `{"data":{"status":"ok"}}` when Laravel can serve the request. This is a liveness check. Run `php artisan migrate:status` to verify the database connection separately.

API exceptions use `{"error":{"status":404,"message":"Not Found"}}`. Validation exceptions also provide field errors in `error.details`. Laravel reports server exceptions through its log configuration and returns a generic 5xx message. It preserves HTTP error headers such as `Allow`. The web app uses a route error boundary and shows an unavailable state with a retry action when its API request fails.

The browser sends requests without credentials. Laravel allows only the configured web origins and the methods needed for the current health endpoint. Extend that policy when authenticated or write endpoints are designed.
