import { rmSync } from "node:fs";

// Next emits a page for the reserved slug even when it invokes notFound().
rmSync(new URL("../out/courses/_empty", import.meta.url), {
  recursive: true,
  force: true,
});
