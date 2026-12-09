import assert from "node:assert/strict";
import { test } from "node:test";
import {
  checkApiHealth,
  isHealthy,
} from "../src/features/platform/services/health.ts";

test("accepts the Laravel health response and rejects mismatched payloads", () => {
  assert.ok(isHealthy({ data: { status: "ok" } }));
  assert.equal(isHealthy({ data: { status: "down" } }), false);
  assert.equal(isHealthy(null), false);
});

test("requests the versioned endpoint and rejects an unhealthy HTTP response", async (context) => {
  const fetch = context.mock.method(globalThis, "fetch", async () =>
    Response.json({ data: { status: "ok" } }, { status: 503 }),
  );

  await assert.rejects(
    checkApiHealth("https://api.example.com/", new AbortController().signal),
    /health check failed/,
  );
  assert.equal(
    fetch.mock.calls[0].arguments[0],
    "https://api.example.com/api/v1/health",
  );
});
