import { expect, test } from "@playwright/test";

test.describe("Startseite Stage 1 MVP (EN & DE)", () => {
  for (const route of [
    {
      path: "/",
      lang: "en",
      h1: /Lighting control for the world/i,
      switchLabel: "DE",
      nextPath: "/de/",
    },
    {
      path: "/de/",
      lang: "de",
      h1: /Lichtsteuerung für die größten Bühnen/i,
      switchLabel: "EN",
      nextPath: "/",
    },
  ]) {
    test(`renders ${route.lang.toUpperCase()} Startseite with zero external CDN requests and zero horizontal overflow`, async ({
      page,
    }) => {
      const externalRequests: string[] = [];
      const failedResponses: string[] = [];

      page.on("request", (req) => {
        const url = new URL(req.url());
        if (url.hostname !== "localhost" && url.hostname !== "127.0.0.1") {
          externalRequests.push(req.url());
        }
      });
      page.on("response", (res) => {
        if (res.status() >= 400) {
          failedResponses.push(`${res.status()} ${res.url()}`);
        }
      });

      await page.goto(route.path, { waitUntil: "networkidle" });

      await expect(page.locator("html")).toHaveAttribute("lang", route.lang);
      await expect(page.locator("h1")).toContainText(route.h1);
      expect(externalRequests, "No external CDN calls allowed (DSGVO)").toEqual([]);
      expect(failedResponses, "All local assets and images must return < 400").toEqual([]);

      const overflow = await page.evaluate(
        () => document.documentElement.scrollWidth > window.innerWidth,
      );
      expect(overflow, "Must have zero horizontal overflow").toBe(false);
    });

    test(`switches language cleanly from ${route.path} to ${route.nextPath}`, async ({
      page,
      isMobile,
    }) => {
      await page.goto(route.path);

      if (isMobile) {
        await page.locator("#mobile-menu-toggle").click();
      }

      const switcher = isMobile
        ? page.locator("#mobile-nav-drawer nav a", { hasText: route.switchLabel })
        : page.locator("header > div nav a", { hasText: route.switchLabel });
      await switcher.first().click();

      await page.waitForURL((url) => url.pathname === route.nextPath);
      const activeLang = page.locator('header a[aria-current="page"]');
      await expect(activeLang.first()).toHaveText(route.switchLabel);
    });
  }

  test("operates grandMA3 console comparator via click and keyboard arrows/Home/End", async ({
    page,
  }) => {
    await page.goto("/de/");

    const tabs = page.locator('[data-console-tabs] [role="tab"]');
    await expect(tabs).toHaveCount(4);
    await expect(tabs.nth(0)).toHaveAttribute("aria-selected", "true");

    const expectPanelImageLoaded = async (panelIndex: number) => {
      const img = page.locator(`[data-console-panel="model-${panelIndex}"] img`);
      await expect(img).toBeVisible();
      const loaded = await img.evaluate(
        (el: HTMLImageElement) => el.complete && el.naturalWidth > 0,
      );
      expect(loaded, `Console panel ${panelIndex} image must load locally`).toBe(true);
    };

    await expectPanelImageLoaded(0);

    await tabs.nth(0).focus();
    await page.keyboard.press("ArrowRight");
    await expect(tabs.nth(1)).toHaveAttribute("aria-selected", "true");
    await expect(tabs.nth(1)).toBeFocused();
    await expect(page.locator('[data-console-panel="model-1"]')).toBeVisible();
    await expect(page.locator('[data-console-panel="model-0"]')).toBeHidden();
    await expectPanelImageLoaded(1);

    await page.keyboard.press("End");
    await expect(tabs.nth(3)).toHaveAttribute("aria-selected", "true");
    await expect(page.locator('[data-console-panel="model-3"]')).toContainText("+16.384 Parameter");
    await expectPanelImageLoaded(3);

    await page.keyboard.press("Home");
    await expect(tabs.nth(0)).toHaveAttribute("aria-selected", "true");
    await expect(page.locator('[data-console-panel="model-0"]')).toBeVisible();
  });

  test("manages focus on mobile drawer open, Escape close, and return to trigger", async ({
    page,
    isMobile,
  }) => {
    test.skip(!isMobile, "Mobile drawer interaction applies to mobile viewport");
    await page.goto("/de/");

    const toggle = page.locator("#mobile-menu-toggle");
    const drawer = page.locator("#mobile-nav-drawer");

    await expect(drawer).toBeHidden();
    await toggle.click();
    await expect(drawer).toBeVisible();
    await expect(toggle).toHaveAttribute("aria-expanded", "true");
    await expect(drawer.locator("a").first()).toBeFocused();

    await page.keyboard.press("Escape");
    await expect(drawer).toBeHidden();
    await expect(toggle).toHaveAttribute("aria-expanded", "false");
    await expect(toggle).toBeFocused();
  });
});

test.describe("Progressive enhancement with JavaScript disabled", () => {
  test.use({ javaScriptEnabled: false });

  test("keeps navigation and all 4 console specification panels readable without JS", async ({
    page,
  }) => {
    await page.goto("/de/");

    await expect(page.locator("h1")).toContainText("Lichtsteuerung");
    const panels = page.locator(".console-panel");
    await expect(panels).toHaveCount(4);
    for (let i = 0; i < 4; i++) {
      await expect(panels.nth(i)).toBeVisible();
    }
  });
});
