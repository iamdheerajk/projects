const encoder = new TextEncoder();
const types = {
  m3u8: "application/vnd.apple.mpegurl",
  ts: "video/mp2t",
  jpg: "image/jpeg",
  vtt: "text/vtt; charset=utf-8",
};

function decode(value) {
  return Uint8Array.from(
    atob(value.replaceAll("-", "+").replaceAll("_", "/")),
    (char) => char.charCodeAt(0),
  );
}

async function authorize(token, secret) {
  if (!secret || secret.length < 32 || token.length > 512) return null;
  const [payload, signature, extra] = token.split(".");
  if (extra !== undefined || !payload || !signature) return null;
  try {
    const key = await crypto.subtle.importKey(
      "raw",
      encoder.encode(secret),
      { name: "HMAC", hash: "SHA-256" },
      false,
      ["verify"],
    );
    if (
      !(await crypto.subtle.verify(
        "HMAC",
        key,
        decode(signature),
        encoder.encode(payload),
      ))
    )
      return null;
    const { p, exp } = JSON.parse(new TextDecoder().decode(decode(payload)));
    const now = Math.floor(Date.now() / 1000);
    if (
      !Number.isInteger(exp) ||
      exp <= now ||
      exp > now + 1800 ||
      !/^streams\/[1-9]\d*\/[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(
        p,
      )
    )
      return null;
    return p;
  } catch {
    return null;
  }
}

export default {
  async fetch(request, env, context) {
    const { origin, pathname } = new URL(request.url);
    const allowed = (env.ALLOWED_ORIGINS ?? "")
      .split(",")
      .map((value) => value.trim());
    const caller = request.headers.get("Origin");
    const headers = new Headers({
      "Cache-Control": "private, no-store",
      "Referrer-Policy": "no-referrer",
      "X-Content-Type-Options": "nosniff",
      Vary: "Origin",
    });
    const error = (status) => new Response(null, { status, headers });
    if (caller && !allowed.includes(caller)) return error(403);
    if (caller) headers.set("Access-Control-Allow-Origin", caller);
    if (request.method === "OPTIONS") {
      headers.set("Access-Control-Allow-Methods", "GET, HEAD, OPTIONS");
      headers.set("Access-Control-Allow-Headers", "Range");
      headers.set("Access-Control-Max-Age", "600");
      return error(204);
    }
    if (!["GET", "HEAD"].includes(request.method)) return error(405);

    const match = pathname.match(
      /^\/hls\/([A-Za-z0-9_.-]+)\/(master\.m3u8|poster\.jpg|captions\.vtt|v\d{1,4}\/(?:index\.m3u8|\d{5}\.ts))$/,
    );
    if (!match) return error(404);
    const prefix = await authorize(match[1], env.VIDEO_SIGNING_KEY);
    if (!prefix) return error(403);
    const name = match[2];
    const objectKey = `${prefix}/${name}`;
    const type = types[name.split(".").at(-1)];

    // Only this Worker can populate the cache namespace. Check the grant before every lookup.
    const cache = globalThis.caches?.default;
    const cacheKey = new Request(`${origin}/__video_cache/${objectKey}`);
    const range = request.headers.get("Range");
    const cached =
      !range && request.method === "GET" && cache
        ? await cache.match(cacheKey).catch(() => undefined)
        : undefined;
    headers.set("Content-Type", type);
    headers.set("Accept-Ranges", "bytes");
    headers.set(
      "Access-Control-Expose-Headers",
      "Content-Range, Accept-Ranges",
    );
    const log = (result) => {
      if (env.VIDEO_REQUEST_LOG === "true")
        console.log(JSON.stringify({ event: "video_object", result, type }));
    };
    if (cached) {
      headers.set("Content-Length", cached.headers.get("Content-Length"));
      log("hit");
      return new Response(cached.body, { headers });
    }

    if (request.method === "HEAD") {
      const object = await env.VIDEO_BUCKET.head(objectKey);
      log("r2_head");
      if (!object) return error(404);
      headers.set("Content-Length", String(object.size));
      return error(200);
    }
    if (
      range &&
      (!/^bytes=\d+-\d*$|^bytes=-\d+$/.test(range) || range.length > 48)
    )
      return error(416);
    let object;
    try {
      object = await env.VIDEO_BUCKET.get(
        objectKey,
        range ? { range: request.headers } : undefined,
      );
    } catch (error) {
      if (range && /range/i.test(error.message))
        return new Response(null, { status: 416, headers });
      throw error;
    }
    log("r2_get");
    if (!object) return error(404);
    if (range && object.range) {
      const { offset, length } = object.range;
      if (
        !Number.isFinite(offset) ||
        !Number.isFinite(length) ||
        offset >= object.size ||
        length <= 0
      ) {
        await object.body.cancel();
        return error(416);
      }
      headers.set(
        "Content-Range",
        `bytes ${offset}-${offset + length - 1}/${object.size}`,
      );
      headers.set("Content-Length", String(length));
      return new Response(object.body, { status: 206, headers });
    }
    headers.set("Content-Length", String(object.size));
    const response = new Response(object.body, { headers });
    if (cache && !range) {
      const copy = response.clone();
      context.waitUntil(
        cache
          .put(
            cacheKey,
            new Response(copy.body, {
              headers: {
                "Content-Length": String(object.size),
                "Content-Type": type,
                "Cache-Control": "public, max-age=86400",
              },
            }),
          )
          .catch(() => undefined),
      );
    }
    return response;
  },
};
