import assert from "node:assert/strict";
import { createHmac } from "node:crypto";
import { test } from "node:test";
import worker from "./worker.mjs";

const signingKey = "synthetic-test-fixture-for-hls-grants";
const prefix = "streams/7/a43d593f-68e3-43ee-8d50-fa8a993099c0";
const origin = "https://academy.example.test";
const edge = "https://video.example.test";

function grant(p, expires = Math.floor(Date.now() / 1000) + 60) {
  const payload = Buffer.from(JSON.stringify({ p, exp: expires })).toString(
    "base64url",
  );
  return `${payload}.${createHmac("sha256", signingKey).update(payload).digest("base64url")}`;
}

test("validates each media request before reading storage or a shared cache", async () => {
  const cached = new Map();
  const pending = [];
  globalThis.caches = {
    default: {
      match: async (key) => cached.get(key.url)?.clone(),
      put: async (key, response) => {
        cached.set(key.url, response);
      },
    },
  };
  const operations = [];
  const env = {
    VIDEO_SIGNING_KEY: signingKey,
    ALLOWED_ORIGINS: origin,
    VIDEO_BUCKET: {
      get: async (key, options) => {
        operations.push(key);
        if (!key.startsWith(prefix + "/")) return null;
        return options?.range
          ? {
              size: 20,
              range: { offset: 0, length: 4 },
              body: new Response("test").body,
            }
          : { size: 4, body: new Response("test").body };
      },
    },
  };
  const fetchObject = (suffix, token = grant(prefix), options = {}) =>
    worker.fetch(
      new Request(`${edge}/hls/${token}/${suffix}`, {
        ...options,
        headers: { Origin: origin, ...options.headers },
      }),
      env,
      { waitUntil: (promise) => pending.push(promise) },
    );
  try {
    for (const name of [
      "master.m3u8",
      "v360/index.m3u8",
      "v360/00000.ts",
      "poster.jpg",
      "captions.vtt",
    ]) {
      const response = await fetchObject(name);
      assert.equal(response.status, 200);
      assert.equal(response.headers.get("Access-Control-Allow-Origin"), origin);
      assert.equal(response.headers.get("Cache-Control"), "private, no-store");
      assert.equal(await response.text(), "test");
    }
    await Promise.all(pending);
    assert.equal(operations.length, 5);
    assert.equal(await (await fetchObject("v360/00000.ts")).text(), "test");
    assert.equal(operations.length, 5);
    const valid = grant(prefix);
    const [payload, signature] = valid.split(".");
    const tampered = `${payload}.${signature[0] === "A" ? "B" : "A"}${signature.slice(1)}`;
    assert.equal((await fetchObject("v360/00000.ts", tampered)).status, 403);
    assert.equal(
      (await fetchObject("v360/00000.ts", grant(prefix, 1))).status,
      403,
    );
    assert.equal(
      (await fetchObject("master.m3u8", grant("sources/demo"))).status,
      403,
    );
    assert.equal(
      (await fetchObject("master.m3u8", valid, { headers: { Origin: edge } }))
        .status,
      403,
    );
    assert.equal(operations.length, 5);
    assert.equal(
      (await fetchObject("v360/00000.ts", grant(prefix.replace("/7/", "/8/"))))
        .status,
      404,
    );
    const partial = await fetchObject("v360/00000.ts", valid, {
      headers: { Range: "bytes=0-3" },
    });
    assert.equal(partial.status, 206);
    assert.equal(partial.headers.get("Content-Range"), "bytes 0-3/20");
    assert.equal(await partial.text(), "test");
    assert.equal(
      (
        await fetchObject("v360/00000.ts", valid, {
          headers: { Range: "bytes=0-3,5-8" },
        })
      ).status,
      416,
    );
  } finally {
    delete globalThis.caches;
  }
});
