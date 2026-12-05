import AxeBuilder from "@axe-core/playwright";
import { expect, test } from "@playwright/test";

const routes = [
  "/",
  "/de/",
  "/grandma3",
  "/de/grandma3",
  "/downloads",
  "/de/downloads",
  "/ma-university",
  "/de/ma-university",
  "/news",
  "/de/news",
  "/imprint",
  "/de/impressum",
];

test.describe("WCAG 2.2 AA accessibility scans across all 5 templates", () => {
  for (const path of routes) {
    test(`has zero axe WCAG 2.2 AA violations on ${path}`, async ({ page }) => {
      await page.goto(path, { waitUntil: "networkidle" });

      const results = await new AxeBuilder({ page })
        .withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"])
        .analyze();

      expect(results.violations, JSON.stringify(results.violations, null, 2)).toEqual([]);
    });
  }
});
