import { expect, test } from "@playwright/test";

const PRIMARY_LINKS = ["grandMA3", "Network", "MA University", "Support", "News"];
const PRIMARY_LINKS_DE = ["grandMA3", "Netzwerk", "MA University", "Support", "News"];

test.describe("Support information architecture (EN & DE)", () => {
  for (const route of [
    {
      path: "/",
      links: PRIMARY_LINKS,
      navLabel: "Primary navigation",
      cta: "Contact",
      contactPath: "/support/contact",
    },
    {
      path: "/de/",
      links: PRIMARY_LINKS_DE,
      navLabel: "Hauptnavigation",
      cta: "Kontakt",
      contactPath: "/de/support/kontakt",
    },
  ]) {
    test(`header lists grandMA3, Network, MA University, Support, News in order on ${route.path}`, async ({
      page,
      isMobile,
    }) => {
      await page.goto(route.path);

      if (isMobile) {
        await page.locator("#mobile-menu-toggle").click();
        await expect(page.locator("#mobile-nav-drawer > a")).toHaveText(route.links);
      } else {
        await expect(page.locator(`header nav[aria-label="${route.navLabel}"] a`)).toHaveText(
          route.links,
        );
      }
    });

    test(`${route.cta} action opens Contact & Hotline from ${route.path}`, async ({
      page,
      isMobile,
    }) => {
      await page.goto(route.path);

      if (isMobile) {
        await page.locator("#mobile-menu-toggle").click();
        await page.locator("#mobile-nav-drawer a", { hasText: route.cta }).last().click();
      } else {
        await page.locator("header > div > div a", { hasText: route.cta }).click();
      }

      await page.waitForURL((url) => url.pathname === route.contactPath);
      await expect(page.locator("h1")).toContainText(/Contact & Hotline|Kontakt & Hotline/);
    });
  }

  test("footer lists Intellectual Property and Sitemap next to the existing legal pages", async ({
    page,
  }) => {
    await page.goto("/");
    const legal = page.locator("footer a");
    for (const label of [
      "Imprint",
      "Privacy Policy",
      "Terms & Conditions",
      "Intellectual Property",
      "Sitemap",
    ]) {
      await expect(legal.filter({ hasText: label })).toHaveCount(1);
    }
  });

  test("Downloads stays at /downloads after moving under Support", async ({ page }) => {
    const res = await page.goto("/downloads");
    expect(res?.status()).toBe(200);
    await expect(page.locator("h1")).toContainText("Downloads");
  });

  test("the e2e upload-guard fixture page stays out of the XML sitemap", async ({ request }) => {
    const index = await (await request.get("/?type=1533906435")).text();
    const sitemapUrls = [...index.matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) =>
      (m[1] ?? "").replace(/&amp;/g, "&"),
    );
    expect(sitemapUrls.length).toBeGreaterThan(0);
    const locs = (
      await Promise.all(sitemapUrls.map(async (url) => (await request.get(url)).text()))
    ).join("");
    expect(locs).toMatch(/<loc>https?:\/\/[^<]+\/support\/request<\/loc>/);
    expect(locs).not.toContain("/e2e-upload-guard");
  });
});

test.describe("Support rail-and-canvas template (EN & DE)", () => {
  const pages = [
    { path: "/support", current: "Overview" },
    { path: "/support/contact", current: "Contact & Hotline" },
    { path: "/support/online-manuals", current: "Online Manuals" },
    { path: "/de/support", current: "Überblick" },
    { path: "/de/support/kontakt", current: "Kontakt & Hotline" },
    { path: "/de/support/online-manuals", current: "Online-Manuals" },
  ];

  for (const { path, current } of pages) {
    test(`rail marks the current page and pins the hotline on ${path}`, async ({ page }) => {
      await page.goto(path);

      await expect(page.locator('aside nav a[aria-current="page"]')).toHaveText(current);
      await expect(page.locator('aside nav a[aria-current="page"]')).toHaveCount(1);
      await expect(page.locator('aside a[href="tel:+49525168886599"]')).toContainText(
        "+49 5251 68 88 65 99",
      );
    });
  }

  test("rail renders before the content and the hotline is reachable first on mobile", async ({
    page,
    isMobile,
  }) => {
    test.skip(!isMobile, "Stacking order only matters on the mobile viewport");
    await page.goto("/support");

    const railBox = await page.locator("aside").boundingBox();
    const canvasBox = await page.locator("main section > div > div").last().boundingBox();
    expect(railBox && canvasBox && railBox.y < canvasBox.y).toBe(true);
    await expect(page.locator("aside a[href^='tel:']")).toBeVisible();
  });

  test("keyboard Tab order reaches the hotline before the section menu", async ({ page }) => {
    await page.goto("/support");
    await page.locator("aside a[href^='tel:']").focus();
    await page.keyboard.press("Tab");
    await expect(page.locator("aside nav a").first()).toBeFocused();
  });
});

test.describe("link-ledger Content Block", () => {
  test("ledger rows render as single links with title and mono metadata (EN & DE)", async ({
    page,
  }) => {
    await page.goto("/support/fixture-share");
    const rows = page.locator("main section section ul > li > a");
    await expect(rows).toHaveCount(3);
    await expect(rows.first()).toHaveAttribute("href", "https://fixtureshare.malighting.com");
    await expect(rows.first()).toContainText("Open MA Fixture Share");
    await expect(rows.first()).toContainText("fixtureshare.malighting.com");
    await expect(page.locator("main section section h2")).toHaveText([
      "MA Fixture Share",
      "GDTF Share",
    ]);

    await page.goto("/de/support/fixture-share");
    await expect(page.locator("main section section ul > li > a").first()).toContainText(
      "MA Fixture Share öffnen",
    );
  });

  test("an empty ledger renders its headline and intro but no list", async ({ page }) => {
    await page.goto("/en-only-notice");
    const ledger = page
      .locator("section", { has: page.locator("h2", { hasText: "Release channels" }) })
      .last();
    await expect(ledger).toContainText("No release channels are listed yet.");
    await expect(ledger.locator("ul")).toHaveCount(0);
  });
});

test.describe("Support content (EN & DE)", () => {
  test("Online Manuals lists 14 grandMA3 manual links pointing at help.malighting.com", async ({
    page,
  }) => {
    await page.goto("/support/online-manuals");
    await expect(
      page.locator('main a[href^="https://help.malighting.com/grandMA3/latest/"]'),
    ).toHaveCount(14);
    await expect(page.locator("main section section h2")).toHaveText([
      "grandMA3",
      "grandMA2",
      "dot2",
      "MA Network Switch",
    ]);
    await expect(page.locator('main a[href^="https://help.malighting.com/"]')).toHaveCount(28);
  });

  test("hub offers the hotline, request form, and self-service channels in urgency order", async ({
    page,
  }) => {
    await page.goto("/support");
    await expect(page.locator("main section section h2")).toHaveText([
      "Get help now",
      "Help yourself",
    ]);
    await expect(page.locator('main section section a[href="tel:+49525168886599"]')).toHaveCount(1);
    await expect(page.locator('main section section a[href="/support/request"]')).toHaveCount(1);
    await expect(
      page.locator('main section section a[href="https://forum.malighting.com/"]'),
    ).toHaveCount(1);
  });

  test("contact page separates local, central, and emergency support", async ({ page }) => {
    await page.goto("/support/contact");
    await expect(page.locator("main section section h2")).toHaveText([
      "Local support",
      "Central support",
      "Emergency hotline",
    ]);
    await expect(
      page.locator("main section section", {
        has: page.locator("h2", { hasText: "Central support" }),
      }),
    ).toContainText("Monday to Friday from 8:30 to 17:00");
  });

  for (const route of [
    {
      path: "/sitemap",
      labels: [
        "Support",
        "Online Manuals",
        "Fixture Share",
        "Downloads",
        "Contact & Hotline",
        "Support Request",
      ],
    },
    {
      path: "/de/sitemap",
      labels: [
        "Support",
        "Online-Manuals",
        "Fixture Share",
        "Downloads",
        "Kontakt & Hotline",
        "Support-Anfrage",
      ],
    },
  ]) {
    test(`Sitemap lists Support and its five child pages on ${route.path}`, async ({ page }) => {
      await page.goto(route.path);
      const links = page.locator("main .vantage-prose a");
      for (const label of route.labels) {
        await expect(
          links.filter({
            hasText: new RegExp(`^\\s*${label.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")}\\s*$`),
          }),
        ).toHaveCount(1);
      }
    });
  }

  test("DE Support pages render German headings without falling back to EN", async ({ page }) => {
    await page.goto("/de/support");
    await expect(page.locator("main section section h2")).toHaveText([
      "Hilfe jetzt",
      "Selbst nachschlagen",
    ]);
    await page.goto("/de/support/kontakt");
    await expect(page.locator("h1")).toHaveText("Kontakt & Hotline");
    await expect(page.locator("main section section h2")).toHaveText([
      "Lokaler Support",
      "Zentraler Support",
      "Notfall-Hotline",
    ]);
  });

  test("Intellectual Property page links to the official registration lists", async ({ page }) => {
    await page.goto("/intellectual-property");
    await expect(page.locator("h1")).toHaveText("Intellectual Property");
    await expect(
      page.locator('.vantage-prose a[href="https://www.malighting.com/intellectual-property/"]'),
    ).toHaveCount(1);
    await page.goto("/de/intellectual-property");
    await expect(
      page.locator('.vantage-prose a[href="https://www.malighting.com/de/intellectual-property/"]'),
    ).toHaveCount(1);
  });
});
