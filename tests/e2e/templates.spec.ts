import { expect, test } from "@playwright/test";

test.describe("Stage 2 multi-template routes (EN & DE)", () => {
  test("renders Product Detail (spec-sheet) with semantic table in EN and DE", async ({ page }) => {
    await page.goto("/grandma3", { waitUntil: "networkidle" });
    await expect(page.locator("h1")).toContainText("grandMA3 full-size");
    await expect(page.locator("table th[scope='col']")).toHaveCount(3);
    await expect(page.locator("table")).toContainText("20,480");

    await page.goto("/de/grandma3", { waitUntil: "networkidle" });
    await expect(page.locator("h1")).toContainText("grandMA3 full-size");
    await expect(page.locator("table")).toContainText("20.480");
  });

  test("renders Downloads with FAL file table, working download link, and empty collection state", async ({
    page,
    request,
  }) => {
    await page.goto("/downloads", { waitUntil: "networkidle" });
    await expect(page.locator("h1")).toContainText("Downloads");

    const downloadLinks = page.locator("table a[download]");
    await expect(downloadLinks).toHaveCount(3);
    const firstHref = await downloadLinks.first().getAttribute("href");
    expect(firstHref).toBeTruthy();

    const fileRes = await request.get(firstHref as string);
    expect(fileRes.status()).toBe(200);

    // Second collection is intentionally empty -> verifies localized empty-state grey path
    await expect(page.locator("[data-downloads-empty]")).toContainText(
      "No downloadable files are currently assigned",
    );

    await page.goto("/de/downloads", { waitUntil: "networkidle" });
    await expect(page.locator("[data-downloads-empty]")).toContainText(
      "Dieser Sammlung sind derzeit keine Dateien zugeordnet",
    );
  });

  test("renders ext:news List & Detail in EN and DE, including EN fallback for untranslated DE story", async ({
    page,
  }) => {
    await page.goto("/news", { waitUntil: "networkidle" });
    await expect(page.locator("h1")).toContainText("Latest Productions & News");
    await expect(page.locator("#news article")).toHaveCount(3);
    const listImages = page.locator("#news article img");
    await expect(listImages).toHaveCount(3);
    const firstListLoaded = await listImages
      .first()
      .evaluate((el: HTMLImageElement) => el.complete && el.naturalWidth > 0);
    expect(firstListLoaded).toBe(true);

    // Click first article to open Detail view
    await page.locator("#news article h3 a").first().click();
    await page.waitForLoadState("networkidle");
    await expect(page.locator("h1")).toBeVisible();
    await expect(page.locator("article a")).toContainText("Back to News & References");
    const detailImg = page.locator("article img").first();
    await expect(detailImg).toBeVisible();
    const detailLoaded = await detailImg.evaluate(
      (el: HTMLImageElement) => el.complete && el.naturalWidth > 0,
    );
    expect(detailLoaded).toBe(true);

    // Verify DE News list shows translated DE items AND falls back cleanly to EN for untranslated 3rd item
    await page.goto("/de/news", { waitUntil: "networkidle" });
    await expect(page.locator("#news article")).toHaveCount(3);
    await expect(page.locator("#news")).toContainText("YOK Studios setzt Stadion-Show");
    await expect(page.locator("#news")).toContainText("MA Lighting secures design patent victory");
  });

  test("renders Legal template (document-with-sticky-rail) and enforces strict page mode on untranslated DE page", async ({
    page,
    request,
  }) => {
    await page.goto("/de/impressum", { waitUntil: "networkidle" });
    await expect(page.locator("h1")).toContainText("Impressum");
    await expect(page.locator(".vantage-prose")).toContainText("MA Lighting International GmbH");
    await expect(page.locator('aside nav a[aria-current="page"]')).toContainText("Impressum");

    const enOnlyOk = await request.get("/en-only-notice");
    expect(enOnlyOk.status()).toBe(200);

    const deStrictMissing = await request.get("/de/en-only-notice");
    expect(deStrictMissing.status()).toBe(404);
  });
});
