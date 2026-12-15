import assert from "node:assert/strict";
import { chromium } from "playwright-core";
const base = process.env.WEB_ORIGIN ?? "http://127.0.0.1:3118";
const password = process.env.QA_PASSWORD;
assert(password, "Supply the synthetic fixture password in QA_PASSWORD.");
const routes = {
  student: [
    "student",
    "student/library",
    "student/explore",
    "student/community",
    "student/portfolio",
    "student/certificates",
    "student/assignments",
    "student/career",
    "student/projects",
    "student/skills",
    "student/progress",
    "student/focus",
    "student/orders",
    "student/notifications",
  ],
  admin: [
    "admin",
    "admin/business",
    "admin/courses",
    "admin/users",
    "admin/community",
    "admin/commerce",
    "admin/automation",
    "admin/operations",
    "admin/career",
    "admin/reviews",
    "admin/mentor",
    "admin/project-skills",
  ],
  instructor: ["instructor", "instructor/courses", "instructor/reviews"],
  mentor: ["mentor"],
  "project-manager": ["project-manager"],
};
const browser = await chromium.launch({
  executablePath: process.env.CHROMIUM_PATH ?? "/usr/bin/chromium",
});
try {
  for (const [role, paths] of Object.entries(routes)) {
    const page = await browser.newPage();
    const failures = [];
    page.on("pageerror", (e) => failures.push(e.message));
    page.on("response", (r) => {
      if (r.url().includes("/api/v1/") && r.status() >= 400)
        failures.push(r.status() + " " + new URL(r.url()).pathname);
    });
    await page.goto(base + "/login/");
    await page.getByLabel("Email address").fill(role + "@audit.example.test");
    await page.getByLabel("Password", { exact: true }).fill(password);
    await page.getByRole("button", { name: "Log in", exact: true }).click();
    await page.waitForURL("**/account/");
    for (const path of paths) {
      await page.goto(base + "/" + path + "/", { waitUntil: "networkidle" });
      assert.equal(new URL(page.url()).pathname, "/" + path + "/");
      assert((await page.locator("h1,h2").count()) > 0, path);
      if (path === "student/community")
        assert.equal(await page.getByRole("main").count(), 1);
    }
    console.log(role, paths.length, "routes", failures);
    assert.deepEqual(failures, []);
    await page.close();
  }
} finally {
  await browser.close();
}
