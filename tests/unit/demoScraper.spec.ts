import { describe, expect, it, vi } from "vitest";
import {
  type DemoManifest,
  type ScrapeTargetCatalog,
  assertAllowedUrl,
  assertSafeSlotId,
  detectImageFormat,
  extractFirstContentImage,
  extractNewsPage,
  extractProductPage,
  fetchAllowed,
  normalizeText,
  runScrape,
  sanitizeRichHtml,
} from "../../scripts/lib/demoScraper.ts";

const PNG_BYTES = new Uint8Array([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a, 0, 0, 0, 0]);
const JPG_BYTES = new Uint8Array([0xff, 0xd8, 0xff, 0xe0, 0, 0, 0, 0, 0, 0, 0, 0]);
const WEBP_BYTES = new Uint8Array([0x52, 0x49, 0x46, 0x46, 0x24, 0, 0, 0, 0x57, 0x45, 0x42, 0x50]);

function makeByteResponse(
  bytes: Uint8Array,
  status = 200,
  headers: Record<string, string> = {},
): Response {
  const copy = new Uint8Array(bytes.byteLength);
  copy.set(bytes);
  return new Response(copy.buffer, { status, headers });
}

function makeHtmlResponse(html: string, status = 200): Response {
  return new Response(html, { status, headers: { "content-type": "text/html; charset=utf-8" } });
}

describe("demoScraper security & trust-boundary guards", () => {
  it("allows HTTPS URLs on www.malighting.com and xom.malighting.com", () => {
    expect(
      assertAllowedUrl("https://www.malighting.com/product/grandma3-full-size-4010500/").host,
    ).toBe("www.malighting.com");
    expect(
      assertAllowedUrl(
        "/fileadmin/_processed_/arena.jpg",
        "https://www.malighting.com/news/article/test/",
      ).href,
    ).toBe("https://www.malighting.com/fileadmin/_processed_/arena.jpg");
    expect(
      assertAllowedUrl(
        "https://xom.malighting.com/xom-rest/assets/abc/preview?mimeType=image%2Fpng",
      ).host,
    ).toBe("xom.malighting.com");
  });

  it("blocks SSRF attempts to metadata IPs, HTTP schemes, credentials, and external hosts", () => {
    expect(() => assertAllowedUrl("http://169.254.169.254/latest/meta-data/")).toThrow(
      /Disallowed protocol/,
    );
    expect(() => assertAllowedUrl("https://169.254.169.254/latest/meta-data/")).toThrow(
      /Disallowed host/,
    );
    expect(() => assertAllowedUrl("http://www.malighting.com/product/x")).toThrow(
      /Disallowed protocol/,
    );
    expect(() => assertAllowedUrl("https://evil.example/payload.png")).toThrow(/Disallowed host/);
    expect(() => assertAllowedUrl("https://user:pass@www.malighting.com/")).toThrow(/Credentials/);
    expect(() => assertAllowedUrl("not a valid url")).toThrow(/Malformed URL/);
  });

  it("rejects path-traversal and unknown demo slot IDs", () => {
    expect(assertSafeSlotId("hero")).toBe("hero");
    expect(() => assertSafeSlotId("../etc/passwd")).toThrow(/Invalid demo slot/);
    expect(() => assertSafeSlotId("unknown-slot")).toThrow(/Invalid demo slot/);
  });

  it("validates JPEG, PNG, and WebP magic bytes and rejects disguised SVG/HTML payloads", () => {
    expect(detectImageFormat(PNG_BYTES)).toBe("png");
    expect(detectImageFormat(JPG_BYTES)).toBe("jpg");
    expect(detectImageFormat(WEBP_BYTES)).toBe("webp");
    expect(detectImageFormat(new Uint8Array([1, 2, 3]))).toBeNull();
    const fakeSvg = new TextEncoder().encode('<svg onload="alert(1)"></svg>');
    expect(detectImageFormat(fakeSvg)).toBeNull();
  });

  it("strips script tags, event handlers, iframes, and javascript: links in sanitizeRichHtml", () => {
    const hostile =
      "<!-- ignored comment -->" +
      '<h2 onclick="alert(1)">Headline</h2>' +
      '<p class="lead">Safe <strong>bold</strong> &amp; <em>italic</em><br><img src=x onerror=alert(1)></p>' +
      "<ul><li>Item</li><li>   </li></ul>" +
      '<script>fetch("https://evil.example")</script>' +
      '<iframe src="https://evil.example"></iframe>' +
      '<p><a href="javascript:alert(1)">Click</a></p>' +
      "<p>   </p>";
    const sanitized = sanitizeRichHtml(hostile);
    expect(sanitized).toBe(
      "<h2>Headline</h2><p>Safe <strong>bold</strong> &amp; <em>italic</em><br></p><ul><li>Item</li></ul><p>Click</p>",
    );
    expect(sanitized).not.toMatch(/script|iframe|onerror|onclick|javascript:|<img|comment/i);
  });

  it("blocks redirect hops to untrusted external origins and excessive redirect chains", async () => {
    const fetchMock = vi.fn<typeof fetch>().mockResolvedValueOnce(
      new Response(null, {
        status: 302,
        headers: { location: "https://evil.example/steal" },
      }),
    );
    await expect(
      fetchAllowed("https://www.malighting.com/news/", { fetchFn: fetchMock }),
    ).rejects.toThrow(/Disallowed host/);

    const missingLocMock = vi
      .fn<typeof fetch>()
      .mockResolvedValueOnce(new Response(null, { status: 301 }));
    await expect(
      fetchAllowed("https://www.malighting.com/news/", { fetchFn: missingLocMock }),
    ).rejects.toThrow(/missing Location/);

    const loopMock = vi.fn<typeof fetch>().mockImplementation(
      async () =>
        new Response(null, {
          status: 302,
          headers: { location: "https://www.malighting.com/loop" },
        }),
    );
    await expect(
      fetchAllowed("https://www.malighting.com/loop", { fetchFn: loopMock, maxRedirects: 1 }),
    ).rejects.toThrow(/Too many redirects/);
  });

  it("follows allowlisted HTTPS redirects and enforces byte caps and HTTP status checks", async () => {
    const okRedirect = vi
      .fn<typeof fetch>()
      .mockResolvedValueOnce(
        new Response(null, {
          status: 301,
          headers: { location: "https://xom.malighting.com/xom-rest/assets/1/preview" },
        }),
      )
      .mockResolvedValueOnce(makeByteResponse(PNG_BYTES));

    const received = await fetchAllowed("https://www.malighting.com/img", { fetchFn: okRedirect });
    expect(detectImageFormat(received)).toBe("png");

    const bigHeaderMock = vi
      .fn<typeof fetch>()
      .mockResolvedValueOnce(makeByteResponse(PNG_BYTES, 200, { "content-length": "99999999" }));
    await expect(
      fetchAllowed("https://www.malighting.com/big", { fetchFn: bigHeaderMock, maxBytes: 100 }),
    ).rejects.toThrow(/exceeds byte cap/);

    const bigStreamMock = vi
      .fn<typeof fetch>()
      .mockResolvedValueOnce(makeByteResponse(new Uint8Array(64)));
    await expect(
      fetchAllowed("https://www.malighting.com/stream", { fetchFn: bigStreamMock, maxBytes: 16 }),
    ).rejects.toThrow(/exceeds byte cap/);

    const httpErrorMock = vi
      .fn<typeof fetch>()
      .mockResolvedValueOnce(new Response("Not Found", { status: 404 }));
    await expect(
      fetchAllowed("https://www.malighting.com/missing", { fetchFn: httpErrorMock }),
    ).rejects.toThrow(/HTTP 404/);

    const nullBodyOk = {
      ok: true,
      status: 200,
      headers: new Headers(),
      body: null,
      arrayBuffer: async () => PNG_BYTES.buffer.slice(0),
    } as unknown as Response;
    const nullBodyFetch = vi.fn<typeof fetch>().mockResolvedValueOnce(nullBodyOk);
    const nullBodyBytes = await fetchAllowed("https://www.malighting.com/raw", {
      fetchFn: nullBodyFetch,
      maxBytes: 64,
    });
    expect(detectImageFormat(nullBodyBytes)).toBe("png");

    const nullBodyHuge = vi.fn<typeof fetch>().mockResolvedValueOnce(nullBodyOk);
    await expect(
      fetchAllowed("https://www.malighting.com/raw-big", {
        fetchFn: nullBodyHuge,
        maxBytes: 4,
      }),
    ).rejects.toThrow(/exceeds byte cap/);
  });
});

describe("demoScraper HTML extractors", () => {
  it("extracts product title, XOM srcset image, and technical spec rows while skipping data URIs and external images", () => {
    const html = `
      <html><body>
        <h1>grandMA3 full-size</h1>
        <img class="product-detail__image" itemprop="image" src="data:image/gif;base64,R0lGODlhAQABAAAAACw="
             srcset="https://xom.malighting.com/xom-rest/assets/abc/preview?mimeType=image%2Fpng&width=1170&height=700 1170w" />
        <div id="section-technical-data">
          <table>
            <tr><th>Parameters</th><td>20&nbsp;480 (HTP/LTP)</td></tr>
            <tr><th>Connectors</th><td>6 x DMX512-A Out<br/>3 x etherCON</td></tr>
            <tr><th></th><td>Ignored empty label</td></tr>
          </table>
        </div>
      </body></html>
    `;
    const parsed = extractProductPage(
      html,
      "https://www.malighting.com/product/grandma3-full-size-4010500/",
    );
    expect(parsed.title).toBe("grandMA3 full-size");
    expect(parsed.imageUrl).toBe(
      "https://xom.malighting.com/xom-rest/assets/abc/preview?mimeType=image%2Fpng&width=1170&height=700",
    );
    expect(parsed.specs).toEqual([
      { label: "Parameters", value: "20 480 (HTP/LTP)" },
      { label: "Connectors", value: "6 x DMX512-A Out · 3 x etherCON" },
    ]);

    const fallbackProduct = extractProductPage(
      `<html><body>
        <img class="product-detail__image" src="https://evil.example/a.png" />
        <img class="product-detail__image" src="data:image/gif;base64,AAA" />
        <img class="product-detail__image" src="/fileadmin/console.png" />
      </body></html>`,
      "https://www.malighting.com/product/fallback/",
    );
    expect(fallbackProduct.title).toBe("");
    expect(fallbackProduct.imageUrl).toBe("https://www.malighting.com/fileadmin/console.png");
    expect(fallbackProduct.specs).toEqual([]);
  });

  it("extracts news title, ISO date, teaser, relative image, and sanitized body paragraphs", () => {
    const html = `
      <html>
        <head><meta name="description" content="How grandMA3 supports designing a stadium show" /></head>
        <body>
          <h1>YOK Studios takes creative visions to stage with grandMA3</h1>
          <time datetime="2026-11-13">13-11-2026</time>
          <img class="news-detail__image" src="data:image/gif;base64,AAA" />
          <img class="news-detail__image" src="https://evil.example/ignored.jpg" />
          <img class="news-detail__image" src="/fileadmin/_processed_/6/a/show.jpg" />
          <div class="margin-bottom-medium">
            <p>Short skip</p>
            <p>Designing a stadium show involves much more than deciding what will happen on stage <script>bad()</script>with grandMA3.</p>
          </div>
        </body>
      </html>
    `;
    const parsed = extractNewsPage(html, "https://www.malighting.com/news/article/yok/");
    expect(parsed.title).toBe("YOK Studios takes creative visions to stage with grandMA3");
    expect(parsed.date).toBe("2026-11-13");
    expect(parsed.teaser).toBe("How grandMA3 supports designing a stadium show");
    expect(parsed.imageUrl).toBe("https://www.malighting.com/fileadmin/_processed_/6/a/show.jpg");
    expect(parsed.bodyHtml).toContain("Designing a stadium show");
    expect(parsed.bodyHtml).not.toContain("script");

    const noMetaNews = extractNewsPage(
      `<html><body>
        <h1>Fallback Teaser Story</h1>
        <time datetime="invalid">bad</time>
        <div class="margin-bottom-medium">
          <p>First paragraph automatically supplies the teaser when meta description is omitted.</p>
        </div>
      </body></html>`,
      "https://www.malighting.com/news/article/nometa/",
    );
    expect(noMetaNews.date).toBe("");
    expect(noMetaNews.teaser).toContain("First paragraph automatically supplies");
    expect(noMetaNews.imageUrl).toBeNull();
  });

  it("extracts content image for training pages while ignoring logos and external hosts", () => {
    const html = `
      <html><body>
        <img class="image-embed-item" src="/files/malighting/logo.png" />
        <img class="image-embed-item" src="https://external.example/banner.png" />
        <img class="image-embed-item" src="/files/malighting/_processed_/studio_1170x400.png" />
      </body></html>
    `;
    expect(
      extractFirstContentImage(html, "https://www.malighting.com/ma-university/first-steps/"),
    ).toBe("https://www.malighting.com/files/malighting/_processed_/studio_1170x400.png");
    expect(
      extractFirstContentImage("<html><body></body></html>", "https://www.malighting.com/"),
    ).toBeNull();
  });

  it("truncates long normalized text cleanly", () => {
    expect(normalizeText("  hello   world  ", 10)).toBe("hello wor…");
  });
});

describe("runScrape orchestration and partial-failure grey paths", () => {
  it("scrapes valid slots and degrades gracefully on HTTP errors and invalid image magic bytes", async () => {
    const targets: ScrapeTargetCatalog = {
      products: [
        {
          key: "full-size",
          slot: "console-full-size",
          enUrl: "https://www.malighting.com/product/grandma3-full-size-4010500/",
          deUrl: "https://www.malighting.com/de/produkt/grandma3-full-size-4010500/",
        },
        {
          key: "light",
          slot: "console-light",
          enUrl: "https://www.malighting.com/product/grandma3-light-4010502/",
          deUrl: "https://www.malighting.com/de/produkt/grandma3-light-4010502/",
        },
      ],
      networkUrl: "https://www.malighting.com/product/net/",
      trainingUrl: "https://www.malighting.com/ma-university/first-steps/",
      news: [
        {
          id: "yok",
          imageSlot: "news-yok",
          enUrl: "https://www.malighting.com/news/article/yok/",
          deUrl: "https://www.malighting.com/de/news/artikel/yok/",
        },
        {
          id: "patent",
          imageSlot: "news-patent",
          enUrl: "https://www.malighting.com/news/article/patent/",
        },
      ],
    };

    const responses = new Map<string, () => Response>([
      [
        "https://www.malighting.com/product/grandma3-full-size-4010500/",
        () =>
          makeHtmlResponse(
            '<h1>grandMA3 full-size</h1><img class="product-detail__image" src="https://xom.malighting.com/xom-rest/assets/fs/preview" /><div id="section-technical-data"><table><tr><th>Parameters</th><td>20 480</td></tr></table></div>',
          ),
      ],
      [
        "https://www.malighting.com/de/produkt/grandma3-full-size-4010500/",
        () => new Response("Error", { status: 503 }),
      ],
      [
        "https://www.malighting.com/product/grandma3-light-4010502/",
        () => new Response("Timeout", { status: 504 }),
      ],
      [
        "https://www.malighting.com/product/net/",
        () =>
          makeHtmlResponse(
            '<h1>8Port Node</h1><img class="product-detail__image" src="https://xom.malighting.com/xom-rest/assets/bad-svg/preview" />',
          ),
      ],
      [
        "https://www.malighting.com/ma-university/first-steps/",
        () =>
          makeHtmlResponse(
            '<img class="image-embed-item" src="/files/malighting/training.webp" />',
          ),
      ],
      [
        "https://www.malighting.com/news/article/yok/",
        () =>
          makeHtmlResponse(
            '<h1>YOK EN</h1><time datetime="2026-11-13"></time><img class="news-detail__image" src="/fileadmin/yok.jpg" /><div class="margin-bottom-medium"><p>Stadium lighting show powered by grandMA3 consoles across the arena roof.</p></div>',
          ),
      ],
      [
        "https://www.malighting.com/de/news/artikel/yok/",
        () =>
          makeHtmlResponse(
            '<h1>YOK DE</h1><time datetime="2026-11-13"></time><div class="margin-bottom-medium"><p>Stadion-Lichtshow gesteuert von grandMA3 Konsolen im gesamten Stadion.</p></div>',
          ),
      ],
      [
        "https://www.malighting.com/news/article/patent/",
        () =>
          makeHtmlResponse(
            '<h1>MA Lighting Patent Victory</h1><time datetime="2026-11-18"></time><div class="margin-bottom-medium"><p>Chinese court confirms grandMA3 industrial design protection against counterfeits.</p></div>',
          ),
      ],
      ["https://xom.malighting.com/xom-rest/assets/fs/preview", () => makeByteResponse(PNG_BYTES)],
      [
        "https://xom.malighting.com/xom-rest/assets/bad-svg/preview",
        () => makeByteResponse(new TextEncoder().encode("<svg><script>x</script></svg>")),
      ],
      [
        "https://www.malighting.com/files/malighting/training.webp",
        () => makeByteResponse(WEBP_BYTES),
      ],
      ["https://www.malighting.com/fileadmin/yok.jpg", () => makeByteResponse(JPG_BYTES)],
    ]);

    const fetchMock = vi.fn<typeof fetch>().mockImplementation(async (input) => {
      const url = typeof input === "string" ? input : input.toString();
      const factory = responses.get(url);
      if (!factory) {
        return new Response("Not found", { status: 404 });
      }
      return factory();
    });

    const writtenFiles = new Map<string, Uint8Array>();
    let savedManifest: DemoManifest | null = null;
    const warnings: string[] = [];

    const manifest = await runScrape({
      targets,
      fetchFn: fetchMock,
      writeBinary: async (rel, bytes) => {
        writtenFiles.set(rel, bytes);
      },
      writeJson: async (_rel, payload) => {
        savedManifest = payload;
      },
      warn: (msg) => warnings.push(msg),
      now: () => new Date("2026-12-05T20:00:00.000Z"),
    });

    expect(savedManifest).toEqual(manifest);
    expect(manifest.scrapedAt).toBe("2026-12-05T20:00:00.000Z");
    expect(manifest.images["console-full-size"]?.file).toBe("console-full-size.png");
    expect(manifest.images.hero?.file).toBe("hero.png");
    expect(manifest.images["training-studio"]?.file).toBe("training-studio.webp");
    expect(manifest.images["news-yok"]?.file).toBe("news-yok.jpg");
    expect(manifest.images["network-switch"]).toBeUndefined();
    expect(manifest.products["full-size"]?.deTitle).toBe("grandMA3 full-size");
    expect(manifest.products.light).toBeUndefined();
    expect(manifest.news).toHaveLength(2);
    expect(manifest.news[0]?.de?.title).toBe("YOK DE");
    expect(manifest.news[1]?.de).toBeUndefined();
    expect(writtenFiles.has("images/console-full-size.png")).toBe(true);
    expect(warnings.some((w) => w.includes("invalid image magic bytes"))).toBe(true);
    expect(warnings.some((w) => w.includes('Failed product "light"'))).toBe(true);
  });

  it("handles DE product translations, DE image fallback, and network/training/news errors", async () => {
    const targets: ScrapeTargetCatalog = {
      products: [
        {
          key: "light",
          slot: "console-light",
          enUrl: "https://www.malighting.com/product/light/",
          deUrl: "https://www.malighting.com/de/produkt/light/",
        },
      ],
      networkUrl: "https://www.malighting.com/product/net-fail/",
      trainingUrl: "https://www.malighting.com/ma-university/fail/",
      news: [
        {
          id: "chennai",
          imageSlot: "news-chennai",
          enUrl: "https://www.malighting.com/news/article/en-fail/",
          deUrl: "https://www.malighting.com/de/news/artikel/de-ok/",
        },
        {
          id: "yok",
          imageSlot: "news-yok",
          enUrl: "https://www.malighting.com/news/article/yok-en/",
          deUrl: "https://www.malighting.com/de/news/artikel/yok-de-fail/",
        },
      ],
    };

    const fetchMock = vi.fn<typeof fetch>().mockImplementation(async (input) => {
      const url = typeof input === "string" ? input : input.toString();
      if (url === "https://www.malighting.com/product/light/") {
        return makeHtmlResponse(
          '<h1>grandMA3 light</h1><img class="product-detail__image" src="https://xom.malighting.com/xom-rest/assets/err/preview" /><div id="section-technical-data"><table><tr><th>Parameters</th><td>16 384</td></tr></table></div>',
        );
      }
      if (url === "https://www.malighting.com/de/produkt/light/") {
        return makeHtmlResponse(
          '<h1>grandMA3 light DE</h1><div id="section-technical-data"><table><tr><th>Parameter</th><td>16 384</td></tr></table></div>',
        );
      }
      if (url === "https://www.malighting.com/de/news/artikel/de-ok/") {
        return makeHtmlResponse(
          '<h1>Chennai DE</h1><img class="news-detail__image" src="/fileadmin/de.jpg" /><div class="margin-bottom-medium"><p>Deutsche Projektbeschreibung mit grandMA3 Lichtsteuerung für die gesamte Halle.</p></div>',
        );
      }
      if (url === "https://www.malighting.com/news/article/yok-en/") {
        return makeHtmlResponse(
          '<h1>YOK EN</h1><div class="margin-bottom-medium"><p>Stadium lighting design implemented with grandMA3 full-size consoles and nodes.</p></div>',
        );
      }
      if (url === "https://www.malighting.com/fileadmin/de.jpg") {
        return makeByteResponse(JPG_BYTES);
      }
      return new Response("Unavailable", { status: 503 });
    });

    const warnings: string[] = [];
    const manifest = await runScrape({
      targets,
      fetchFn: fetchMock,
      writeBinary: async () => {},
      writeJson: async () => {},
      warn: (msg) => warnings.push(msg),
    });

    expect(manifest.products.light?.deTitle).toBe("grandMA3 light DE");
    expect(manifest.products.light?.deSpecs[0]?.label).toBe("Parameter");
    expect(manifest.images["news-chennai"]?.file).toBe("news-chennai.jpg");
    expect(manifest.news).toHaveLength(2);
    expect(warnings.some((w) => w.includes('Failed image slot "console-light"'))).toBe(true);
    expect(warnings.some((w) => w.includes("Failed network slot"))).toBe(true);
    expect(warnings.some((w) => w.includes("Failed training slot"))).toBe(true);
    expect(warnings.some((w) => w.includes('Failed EN news "chennai"'))).toBe(true);
    expect(warnings.some((w) => w.includes('Failed DE news "yok"'))).toBe(true);
  });
});
