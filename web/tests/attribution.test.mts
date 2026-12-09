import assert from "node:assert/strict";
import { test } from "node:test";
import { captureAttribution } from "../src/features/marketing/services/attribution.ts";

test("tracks tagged course visits without carrying unrelated search parameters", () => {
  const first = captureAttribution({
    pathname: "/courses/",
    search:
      "?utm_source=launch&utm_medium=email&ref=class-a&email=private%40example.test",
  });
  assert.deepEqual(first, {
    landing_path: "/courses/",
    utm_source: "launch",
    utm_medium: "email",
    ref: "class-a",
  });

  const later = captureAttribution({
    pathname: "/courses/javascript-essentials/",
    search: "?utm_source=community&ref=https%3A%2F%2Fmalformed.test",
  });
  assert.deepEqual(later, {
    landing_path: "/courses/",
    utm_source: "community",
    ref: "class-a",
  });
  assert.deepEqual(
    captureAttribution({ pathname: "/register/", search: "" }),
    later,
  );
});
