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
  "/support",
  "/de/support",
  "/support/online-manuals",
  "/support/fixture-share",
  "/support/contact",
  "/de/support/kontakt",
  "/intellectual-property",
  "/sitemap",
  "/support/request",
  "/de/support/anfrage",
];

test.describe("WCAG 2.2 AA accessibility scans across all 6 templates", () => {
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

test.describe("WCAG 2.2 AA accessibility scan of the support form error state", () => {
  for (const path of ["/support/request", "/de/support/anfrage"]) {
    test(`has zero axe WCAG 2.2 AA violations after a failed submit on ${path}`, async ({
      page,
    }) => {
      await page.goto(path, { waitUntil: "networkidle" });
      await page.locator("form.vantage-form").evaluate((form) => {
        (form as HTMLFormElement).noValidate = true;
      });
      await page.locator(".vantage-form__actions button").click();
      await expect(page.locator("[data-form-error-summary]")).toBeVisible();

      const results = await new AxeBuilder({ page })
        .withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"])
        .analyze();

      expect(results.violations, JSON.stringify(results.violations, null, 2)).toEqual([]);
    });
  }
});
