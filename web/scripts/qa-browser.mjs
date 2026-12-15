import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { chromium } from "playwright-core";
import AxeBuilder from "@axe-core/playwright";

const base = process.env.WEB_ORIGIN ?? "http://127.0.0.1:3118";
const browser = await chromium.launch({
  executablePath: process.env.CHROMIUM_PATH ?? "/usr/bin/chromium",
});
const vitals = await readFile(
  new URL(
    "../node_modules/web-vitals/dist/web-vitals.iife.js",
    import.meta.url,
  ),
  "utf8",
);
try {
  for (const width of [390, 1366]) {
    const context = await browser.newContext({
      viewport: { width, height: 900 },
    });
    await context.addInitScript({
      content:
        vitals +
        ";window.qaVitals={};for(const name of ['LCP','CLS','INP'])webVitals['on'+name](m=>window.qaVitals[name]=m.value,{reportAllChanges:true});",
    });
    const page = await context.newPage();
    for (const path of [
      "/",
      "/courses/",
      "/courses/web-development-foundations/",
      "/about/",
      "/about/f5-coders/",
      "/contact/",
      "/learning-paths/",
      "/career-development/",
      "/workshops-internships/",
      "/projects/",
      "/faq/",
      "/register/",
      "/login/",
      "/privacy/",
      "/terms/",
      "/refund-policy/",
    ]) {
      const response = await page.goto(base + path);
      assert.equal(response.status(), 200, path);
      await page.locator("h1").first().waitFor();
      assert(
        await page.evaluate(
          () => document.documentElement.scrollWidth <= innerWidth,
        ),
        path + " overflows",
      );
      if (path === "/faq/") {
        const summary = page.locator("summary").first();
        await summary.focus();
        await page.keyboard.press("Enter");
        assert(await summary.evaluate((e) => e.parentElement.open));
      }
      if (path === "/") {
        await page.getByRole("button", { name: "Toggle color theme" }).click();
        await page.waitForFunction(
          () => document.documentElement.dataset.theme === "dark",
        );
        await page.getByRole("button", { name: "Toggle color theme" }).click();
        await page.waitForFunction(
          () => document.documentElement.dataset.theme === "light",
        );
        await page.waitForTimeout(500);
        console.log(
          width,
          "home lab metrics",
          await page.evaluate(() => window.qaVitals),
        );
      }
      if (["/", "/courses/", "/login/", "/faq/"].includes(path)) {
        const result = await new AxeBuilder({ page })
          .withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"])
          .analyze();
        console.log(
          width,
          path,
          "accessibility",
          JSON.stringify(
            result.violations.map((v) => [
              v.id,
              v.nodes.length,
              v.nodes[0]?.target,
            ]),
          ),
        );
      }
    }
    await context.close();
  }
} finally {
  await browser.close();
}
