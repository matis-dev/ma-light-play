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

// axe cannot see this barrier: a sticky header covering the control that just took keyboard focus.
// Walking backwards is the case that exposes it, because the browser scrolls the newly focused
// control to the top edge of the viewport, right under the header.
test.describe("Keyboard focus is not hidden under the sticky header (reverse walk)", () => {
  for (const path of ["/support/request", "/de/support/anfrage", "/support"]) {
    test(`no focused control sits under the header while tabbing backwards on ${path}`, async ({
      page,
    }) => {
      await page.goto(path, { waitUntil: "networkidle" });

      const obscured: string[] = [];
      let visited = 0;
      // Shift+Tab from the top of the document lands on the last control, then climbs the page.
      for (let step = 0; step < 300; step++) {
        await page.keyboard.press("Shift+Tab");
        const state = await page.evaluate(() => {
          const el = document.activeElement;
          if (!el || el === document.body || el === document.documentElement) return null;
          const header = document.querySelector("header");
          if (header?.contains(el)) return { inHeader: true, label: "", top: 0, headerBottom: 0 };
          const rect = el.getBoundingClientRect();
          return {
            inHeader: false,
            label: `${el.tagName.toLowerCase()}${el.id ? `#${el.id}` : ""} ${(el.textContent ?? "").replace(/\s+/g, " ").trim().slice(0, 40)}`,
            top: rect.top,
            headerBottom: header?.getBoundingClientRect().bottom ?? 0,
          };
        });
        if (state === null) {
          if (visited > 0) break;
          continue;
        }
        if (state.inHeader) break;
        visited++;
        if (state.top < state.headerBottom - 0.5) {
          obscured.push(
            `${state.label}: top ${Math.round(state.top)}px < header bottom ${Math.round(state.headerBottom)}px`,
          );
        }
      }

      // Guard against a vacuous pass: the walk must really have crossed the page.
      expect(visited).toBeGreaterThan(5);
      expect(obscured, obscured.join("\n")).toEqual([]);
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
