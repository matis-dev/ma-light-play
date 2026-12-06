import { type APIRequestContext, expect, test } from "@playwright/test";

// Crawlers and link scrapers make one request and run no JavaScript, so every check reads raw HTTP responses.

const getHtml = async (request: APIRequestContext, path: string): Promise<string> => {
  const res = await request.get(path);
  expect(res.status(), path).toBe(200);
  return res.text();
};

const metaContent = (html: string, attr: "name" | "property", key: string): string[] =>
  [...html.matchAll(new RegExp(`<meta ${attr}="${key}" content="([^"]*)"`, "g"))].map(
    (m) => m[1] ?? "",
  );

const canonicalOf = (html: string): string =>
  html.match(/<link rel="canonical" href="([^"]+)"/)?.[1] ?? "";

const jsonLdNodes = (html: string): Array<Record<string, unknown>> =>
  [...html.matchAll(/<script type="application\/ld\+json">(.*?)<\/script>/gs)].flatMap((m) => {
    const doc = JSON.parse(m[1] ?? "") as Record<string, unknown>;
    return (doc["@graph"] as Array<Record<string, unknown>> | undefined) ?? [doc];
  });

const sitemapLocs = async (request: APIRequestContext, path: string): Promise<string[]> => {
  const body = await (await request.get(path)).text();
  return [...body.matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => (m[1] ?? "").replace(/&amp;/g, "&"));
};

test.describe("Crawl entry points", () => {
  test("robots.txt is plain text and points at an absolute sitemap.xml", async ({ request }) => {
    const res = await request.get("/robots.txt");
    expect(res.status()).toBe(200);
    expect(res.headers()["content-type"]).toContain("text/plain");
    expect(await res.text()).toMatch(/^Sitemap: https?:\/\/\S+\/sitemap\.xml$/m);
  });

  test("sitemap.xml lists absolute page and article URLs, without the empty detail page or fixtures", async ({
    request,
  }) => {
    const index = await sitemapLocs(request, "/sitemap.xml");
    expect(index.length).toBeGreaterThanOrEqual(2);
    for (const loc of index) {
      expect(loc).toMatch(/^https?:\/\//);
    }
    const locs = (await Promise.all(index.map((url) => sitemapLocs(request, url)))).flat();
    for (const loc of locs) {
      expect(loc).toMatch(/^https?:\/\//);
    }
    expect(locs.some((loc) => loc.endsWith("/grandma3"))).toBe(true);
    expect(locs.some((loc) => loc.endsWith("/news/article/yok-studios-stadium-show"))).toBe(true);
    expect(locs.some((loc) => loc.endsWith("/news/article"))).toBe(false);
    expect(locs.some((loc) => loc.endsWith("/en-only-notice"))).toBe(false);
  });
});

test.describe("Head metadata per route type (EN & DE)", () => {
  const routes = [
    "/",
    "/de/",
    "/grandma3",
    "/news",
    "/support",
    "/news/article/yok-studios-stadium-show",
  ];

  for (const path of routes) {
    test(`${path} carries absolute canonical, description, and a complete share card`, async ({
      request,
    }) => {
      const html = await getHtml(request, path);
      const canonical = canonicalOf(html);
      expect(canonical).toMatch(/^https?:\/\//);
      expect(html).toMatch(/<link rel="alternate" hreflang="x-default" href="https?:\/\//);

      expect(metaContent(html, "name", "description")[0]?.length ?? 0).toBeGreaterThan(20);
      expect(metaContent(html, "property", "og:title")[0]).toBeTruthy();
      expect(metaContent(html, "property", "og:description")[0]).toBeTruthy();
      expect(metaContent(html, "property", "og:url")).toEqual([canonical]);
      expect(metaContent(html, "name", "twitter:card")).toEqual(["summary_large_image"]);
      expect(metaContent(html, "property", "og:locale")).toEqual([
        path.startsWith("/de/") ? "de_DE" : "en_US",
      ]);

      const images = metaContent(html, "property", "og:image");
      expect(images).toHaveLength(1);
      expect(images[0]).toMatch(/^https?:\/\//);
      expect(metaContent(html, "property", "og:image:width")[0]).toMatch(/^[1-9]\d*$/);
      expect(metaContent(html, "property", "og:image:alt")[0]).toBeTruthy();
      const image = await request.get(images[0] as string);
      expect(image.status()).toBe(200);
      expect(image.headers()["content-type"]).toMatch(/^image\//);
    });
  }

  test("a page's own og_image replaces the default share card instead of joining it", async ({
    request,
  }) => {
    const html = await getHtml(request, "/en-only-notice");
    const images = metaContent(html, "property", "og:image");
    expect(images).toHaveLength(1);
    expect(images[0]).not.toContain("og-default.png");
    expect(metaContent(html, "property", "og:image:width")).toHaveLength(1);
  });

  test("titles lead with the page topic and name the brand once", async ({ request }) => {
    expect(await getHtml(request, "/grandma3")).toContain(
      "<title>grandMA3 full-size — MA Lighting</title>",
    );
    const home = (await getHtml(request, "/")).match(/<title>([^<]*)<\/title>/)?.[1] ?? "";
    expect(home.match(/MA Lighting/g)).toHaveLength(1);
    const deHome = (await getHtml(request, "/de/")).match(/<title>([^<]*)<\/title>/)?.[1] ?? "";
    expect(deHome.match(/MA Lighting/g)).toHaveLength(1);
  });
});

test.describe("Structured data", () => {
  test("product pages describe the Organization, WebSite, and Product", async ({ request }) => {
    const types = jsonLdNodes(await getHtml(request, "/grandma3")).map((node) => node["@type"]);
    expect(types).toEqual(["Organization", "WebSite", "Product"]);
  });

  test("news articles carry a dated NewsArticle and og:type article", async ({ request }) => {
    const html = await getHtml(request, "/news/article/yok-studios-stadium-show");
    expect(metaContent(html, "property", "og:type")).toEqual(["article"]);
    const article = jsonLdNodes(html).find((node) => node["@type"] === "NewsArticle");
    expect(article?.headline).toBe("YOK Studios takes creative visions to stage with grandMA3");
    expect(String(article?.datePublished)).toMatch(/^\d{4}-\d{2}-\d{2}T/);
    expect(article?.inLanguage).toBe("en");
  });
});

test("the grandMA3 full-size hero and spec table agree on weight", async ({ request }) => {
  const html = await getHtml(request, "/grandma3");
  expect(html).toContain("44 kg");
  expect(html).not.toContain("32,7 kg");
});
