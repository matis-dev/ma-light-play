import { JSDOM } from "jsdom";

export const ALLOWED_SCRAPE_HOSTS = new Set(["www.malighting.com", "xom.malighting.com"]);

export const DEMO_SLOTS = [
  "hero",
  "console-full-size",
  "console-light",
  "console-compact-xt",
  "console-pu-xl",
  "network-switch",
  "training-studio",
  "news-yok",
  "news-chennai",
  "news-patent",
] as const;

export type DemoSlotId = (typeof DEMO_SLOTS)[number];
export type ImageExt = "jpg" | "png" | "webp";

export interface ProductSpecRow {
  label: string;
  value: string;
}

export interface ScrapedImageEntry {
  file: string;
  ext: ImageExt;
  sourceUrl: string;
}

export interface ScrapedProductEntry {
  slot: DemoSlotId;
  enUrl: string;
  deUrl: string;
  enTitle: string;
  deTitle: string;
  enSpecs: ProductSpecRow[];
  deSpecs: ProductSpecRow[];
}

export interface ScrapedNewsLocale {
  title: string;
  teaser: string;
  bodyHtml: string;
  date: string;
  sourceUrl: string;
}

export interface ScrapedNewsEntry {
  id: "yok" | "chennai" | "patent";
  imageSlot: DemoSlotId;
  en?: ScrapedNewsLocale;
  de?: ScrapedNewsLocale;
}

export interface DemoManifest {
  version: 1;
  scrapedAt: string;
  images: Partial<Record<DemoSlotId, ScrapedImageEntry>>;
  products: Partial<Record<string, ScrapedProductEntry>>;
  news: ScrapedNewsEntry[];
}

export interface ScrapeTargetCatalog {
  products: Array<{
    key: "full-size" | "light" | "compact-xt" | "pu-xl";
    slot: DemoSlotId;
    enUrl: string;
    deUrl: string;
  }>;
  networkUrl: string;
  trainingUrl: string;
  news: Array<{
    id: "yok" | "chennai" | "patent";
    imageSlot: DemoSlotId;
    enUrl: string;
    deUrl?: string;
  }>;
}

export const DEFAULT_TARGETS: ScrapeTargetCatalog = {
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
    {
      key: "compact-xt",
      slot: "console-compact-xt",
      enUrl: "https://www.malighting.com/product/grandma3-compact-xt-4010505/",
      deUrl: "https://www.malighting.com/de/produkt/grandma3-compact-xt-4010505/",
    },
    {
      key: "pu-xl",
      slot: "console-pu-xl",
      enUrl: "https://www.malighting.com/product/grandma3-processing-unit-xl-4010508/",
      deUrl: "https://www.malighting.com/de/produkt/grandma3-processing-unit-xl-4010508/",
    },
  ],
  networkUrl: "https://www.malighting.com/product/grandma3-onpc-8port-node-4k-4010514-1/",
  trainingUrl: "https://www.malighting.com/product/grandma3-onpc-command-wing-xt-4010519/",
  news: [
    {
      id: "yok",
      imageSlot: "news-yok",
      enUrl:
        "https://www.malighting.com/news/article/yok-studios-takes-creative-visions-to-stage-with-grandma3-1545/",
      deUrl:
        "https://www.malighting.com/de/news/artikel/yok-studios-takes-creative-visions-to-stage-with-grandma3-1544/",
    },
    {
      id: "chennai",
      imageSlot: "news-chennai",
      enUrl:
        "https://www.malighting.com/news/article/new-life-worship-center-in-chennai-chooses-grandma3-1541/",
      deUrl:
        "https://www.malighting.com/de/news/artikel/new-life-worship-center-in-chennai-chooses-grandma3-1540/",
    },
    {
      // Intentionally EN-only so DE /de/news preserves fallback-to-EN behavior verified by E2E
      id: "patent",
      imageSlot: "news-patent",
      enUrl:
        "https://www.malighting.com/news/article/ma-lighting-secures-landmark-design-patent-victory-1550/",
    },
  ],
};

const MAX_HTML_BYTES = 2 * 1024 * 1024;
const MAX_IMAGE_BYTES = 8 * 1024 * 1024;
const DEFAULT_TIMEOUT_MS = 15_000;
const MAX_REDIRECTS = 3;

const ALLOWED_RICH_TAGS = new Set(["p", "h2", "h3", "ul", "ol", "li", "strong", "em", "br"]);
const DROP_SUBTREE_TAGS = new Set([
  "script",
  "style",
  "iframe",
  "object",
  "embed",
  "svg",
  "noscript",
  "template",
  "form",
]);

const SLOT_SET = new Set<string>(DEMO_SLOTS);

export function assertSafeSlotId(slot: string): DemoSlotId {
  if (!SLOT_SET.has(slot)) {
    throw new Error(`Invalid demo slot identifier: ${slot}`);
  }
  return slot as DemoSlotId;
}

export function assertAllowedUrl(rawUrl: string, baseUrl?: string): URL {
  let parsed: URL;
  try {
    parsed = baseUrl ? new URL(rawUrl, baseUrl) : new URL(rawUrl);
  } catch {
    throw new Error(`Malformed URL: ${rawUrl}`);
  }

  if (parsed.protocol !== "https:") {
    throw new Error(`Disallowed protocol (${parsed.protocol}) for URL: ${parsed.href}`);
  }
  if (!ALLOWED_SCRAPE_HOSTS.has(parsed.hostname.toLowerCase())) {
    throw new Error(`Disallowed host (${parsed.hostname}) for URL: ${parsed.href}`);
  }
  if (parsed.username !== "" || parsed.password !== "") {
    throw new Error(`Credentials in URL are not allowed: ${parsed.href}`);
  }
  return parsed;
}

export function detectImageFormat(bytes: Uint8Array): ImageExt | null {
  if (bytes.length < 12) {
    return null;
  }
  if (bytes[0] === 0xff && bytes[1] === 0xd8 && bytes[2] === 0xff) {
    return "jpg";
  }
  if (
    bytes[0] === 0x89 &&
    bytes[1] === 0x50 &&
    bytes[2] === 0x4e &&
    bytes[3] === 0x47 &&
    bytes[4] === 0x0d &&
    bytes[5] === 0x0a &&
    bytes[6] === 0x1a &&
    bytes[7] === 0x0a
  ) {
    return "png";
  }
  if (
    bytes[0] === 0x52 &&
    bytes[1] === 0x49 &&
    bytes[2] === 0x46 &&
    bytes[3] === 0x46 &&
    bytes[8] === 0x57 &&
    bytes[9] === 0x45 &&
    bytes[10] === 0x42 &&
    bytes[11] === 0x50
  ) {
    return "webp";
  }
  return null;
}

export function normalizeText(raw: string, maxLength = 500): string {
  const cleaned = raw
    .replace(/\u00a0/g, " ")
    .replace(/\s+/g, " ")
    .trim();
  return cleaned.length > maxLength ? `${cleaned.slice(0, maxLength - 1).trimEnd()}…` : cleaned;
}

function escapeHtmlText(text: string): string {
  return text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
}

function serializeSanitizedNode(node: Node): string {
  if (node.nodeType === 3) {
    return escapeHtmlText(node.textContent ?? "");
  }
  if (node.nodeType !== 1) {
    return "";
  }
  const el = node as Element;
  const tag = el.tagName.toLowerCase();
  if (DROP_SUBTREE_TAGS.has(tag)) {
    return "";
  }

  let inner = "";
  for (const child of Array.from(el.childNodes)) {
    inner += serializeSanitizedNode(child);
  }

  if (tag === "br") {
    return "<br>";
  }
  if (ALLOWED_RICH_TAGS.has(tag)) {
    const trimmed = inner.trim();
    if (trimmed === "" && (tag === "p" || tag === "li" || tag === "h2" || tag === "h3")) {
      return "";
    }
    return `<${tag}>${inner}</${tag}>`;
  }
  return inner;
}

export function sanitizeRichHtml(rawHtml: string): string {
  const dom = new JSDOM(`<body>${rawHtml}</body>`);
  let out = "";
  for (const child of Array.from(dom.window.document.body.childNodes)) {
    out += serializeSanitizedNode(child);
  }
  return out.trim();
}

function pickBestImageSrc(img: Element): string | null {
  const srcset = img.getAttribute("srcset");
  if (srcset) {
    const candidates = srcset
      .split(",")
      .map((part) => part.trim().split(/\s+/)[0] ?? "")
      .filter((url) => url !== "" && !url.startsWith("data:"));
    const first = candidates[0];
    if (first) {
      return first;
    }
  }
  const src = img.getAttribute("src")?.trim() ?? "";
  if (src !== "" && !src.startsWith("data:")) {
    return src;
  }
  return null;
}

export function extractProductPage(
  html: string,
  baseUrl: string,
): { title: string; imageUrl: string | null; specs: ProductSpecRow[] } {
  const doc = new JSDOM(html).window.document;
  const title = normalizeText(doc.querySelector("h1")?.textContent ?? "", 160);

  let imageUrl: string | null = null;
  const productImages = Array.from(
    doc.querySelectorAll('.product-detail__image[itemprop="image"], .product-detail__image'),
  );
  for (const img of productImages) {
    const candidate = pickBestImageSrc(img);
    if (!candidate) {
      continue;
    }
    try {
      imageUrl = assertAllowedUrl(candidate, baseUrl).href;
      break;
    } catch {
      // Skip images pointing outside allowlisted MA Lighting hosts
    }
  }

  const specs: ProductSpecRow[] = [];
  for (const row of Array.from(doc.querySelectorAll("#section-technical-data tr"))) {
    const label = normalizeText(row.querySelector("th")?.textContent ?? "", 120);
    const td = row.querySelector("td");
    const rawValue = td ? td.innerHTML.replace(/<br\s*\/?>/gi, " · ") : "";
    const textValue = new JSDOM(`<body>${rawValue}</body>`).window.document.body.textContent ?? "";
    const value = normalizeText(textValue, 1000);
    if (label !== "" && value !== "") {
      specs.push({ label, value });
    }
  }

  return { title, imageUrl, specs };
}

export function extractNewsPage(
  html: string,
  baseUrl: string,
): {
  title: string;
  teaser: string;
  bodyHtml: string;
  date: string;
  imageUrl: string | null;
} {
  const doc = new JSDOM(html).window.document;
  const title = normalizeText(doc.querySelector("h1")?.textContent ?? "", 180);
  const rawDate = doc.querySelector("time")?.getAttribute("datetime")?.trim() ?? "";
  const date = /^\d{4}-\d{2}-\d{2}/.test(rawDate) ? rawDate.slice(0, 10) : "";

  let imageUrl: string | null = null;
  for (const img of Array.from(doc.querySelectorAll(".news-detail__image, article img"))) {
    const candidate = pickBestImageSrc(img);
    if (!candidate) {
      continue;
    }
    try {
      imageUrl = assertAllowedUrl(candidate, baseUrl).href;
      break;
    } catch {
      // Ignore non-allowlisted image hosts
    }
  }

  const paragraphNodes = Array.from(
    doc.querySelectorAll(".margin-bottom-medium p, .news-text-wrap p, article p"),
  ).filter((p) => normalizeText(p.textContent ?? "").length > 35);

  const selectedParagraphs = paragraphNodes.slice(0, 6);
  const bodyHtml = sanitizeRichHtml(
    selectedParagraphs.map((p) => `<p>${p.innerHTML}</p>`).join(""),
  );

  const metaDesc = normalizeText(
    doc.querySelector('meta[name="description"]')?.getAttribute("content") ?? "",
    240,
  );
  const firstPara = normalizeText(selectedParagraphs[0]?.textContent ?? "", 220);
  const teaser = metaDesc !== "" ? metaDesc : firstPara;

  return { title, teaser, bodyHtml, date, imageUrl };
}

export function extractFirstContentImage(html: string, baseUrl: string): string | null {
  const doc = new JSDOM(html).window.document;
  const imgs = Array.from(
    doc.querySelectorAll(
      '.image-embed-item, .product-detail__image[itemprop="image"], .product-detail__image, main img',
    ),
  );
  for (const img of imgs) {
    const candidate = pickBestImageSrc(img);
    if (!candidate || /logo|icon/i.test(candidate)) {
      continue;
    }
    try {
      return assertAllowedUrl(candidate, baseUrl).href;
    } catch {
      // Skip non-allowlisted hosts
    }
  }
  return null;
}

async function readBoundedBytes(response: Response, maxBytes: number): Promise<Uint8Array> {
  const contentLength = response.headers.get("content-length");
  if (contentLength !== null) {
    const declared = Number(contentLength);
    if (Number.isFinite(declared) && declared > maxBytes) {
      throw new Error(`Response exceeds byte cap (${declared} > ${maxBytes})`);
    }
  }

  if (!response.body) {
    const buf = new Uint8Array(await response.arrayBuffer());
    if (buf.byteLength > maxBytes) {
      throw new Error(`Response exceeds byte cap (${buf.byteLength} > ${maxBytes})`);
    }
    return buf;
  }

  const reader = response.body.getReader();
  const chunks: Uint8Array[] = [];
  let total = 0;

  while (true) {
    const { done, value } = await reader.read();
    if (done) {
      break;
    }
    total += value.byteLength;
    if (total > maxBytes) {
      await reader.cancel();
      throw new Error(`Response exceeds byte cap (${total} > ${maxBytes})`);
    }
    chunks.push(value);
  }

  const out = new Uint8Array(total);
  let offset = 0;
  for (const chunk of chunks) {
    out.set(chunk, offset);
    offset += chunk.byteLength;
  }
  return out;
}

export interface FetchOptions {
  fetchFn?: typeof fetch;
  maxBytes?: number;
  timeoutMs?: number;
  maxRedirects?: number;
}

export async function fetchAllowed(
  rawUrl: string,
  options: FetchOptions = {},
): Promise<Uint8Array> {
  const fetchFn = options.fetchFn ?? fetch;
  const maxBytes = options.maxBytes ?? MAX_HTML_BYTES;
  const timeoutMs = options.timeoutMs ?? DEFAULT_TIMEOUT_MS;
  const maxRedirects = options.maxRedirects ?? MAX_REDIRECTS;

  let current = assertAllowedUrl(rawUrl);

  for (let hop = 0; hop <= maxRedirects; hop++) {
    const response = await fetchFn(current.href, {
      method: "GET",
      redirect: "manual",
      signal: AbortSignal.timeout(timeoutMs),
      headers: {
        "user-agent": "MA-Lighting-TYPO3-Demo-Seeder/0.1 (local demo)",
        accept: "text/html,image/webp,image/png,image/jpeg,*/*;q=0.8",
      },
    });

    if (response.status >= 300 && response.status < 400) {
      const location = response.headers.get("location");
      if (!location) {
        throw new Error(`Redirect (${response.status}) missing Location header at ${current.href}`);
      }
      if (hop === maxRedirects) {
        throw new Error(`Too many redirects (>${maxRedirects}) fetching ${rawUrl}`);
      }
      current = assertAllowedUrl(location, current.href);
      continue;
    }

    if (!response.ok) {
      throw new Error(`HTTP ${response.status} fetching ${current.href}`);
    }

    return await readBoundedBytes(response, maxBytes);
  }

  throw new Error(`Failed to fetch ${rawUrl}`);
}

export interface RunScrapeDeps {
  targets?: ScrapeTargetCatalog;
  fetchFn?: typeof fetch;
  writeBinary: (relativePath: string, bytes: Uint8Array) => Promise<void>;
  writeJson: (relativePath: string, payload: DemoManifest) => Promise<void>;
  warn?: (message: string) => void;
  now?: () => Date;
}

export async function runScrape(deps: RunScrapeDeps): Promise<DemoManifest> {
  const targets = deps.targets ?? DEFAULT_TARGETS;
  const warn = deps.warn ?? ((msg: string) => console.warn(msg));
  const now = deps.now ?? (() => new Date());
  const decoder = new TextDecoder("utf-8");

  const manifest: DemoManifest = {
    version: 1,
    scrapedAt: now().toISOString(),
    images: {},
    products: {},
    news: [],
  };

  const fetchHtml = async (url: string): Promise<string> => {
    const bytes = await fetchAllowed(url, { fetchFn: deps.fetchFn, maxBytes: MAX_HTML_BYTES });
    return decoder.decode(bytes);
  };

  const saveImageSlot = async (slot: DemoSlotId, imageUrl: string | null): Promise<boolean> => {
    const safeSlot = assertSafeSlotId(slot);
    if (!imageUrl) {
      warn(`[scrape] No image URL discovered for slot "${safeSlot}"`);
      return false;
    }
    try {
      const bytes = await fetchAllowed(imageUrl, {
        fetchFn: deps.fetchFn,
        maxBytes: MAX_IMAGE_BYTES,
      });
      const ext = detectImageFormat(bytes);
      if (!ext) {
        warn(`[scrape] Rejected invalid image magic bytes for slot "${safeSlot}" from ${imageUrl}`);
        return false;
      }
      const file = `${safeSlot}.${ext}`;
      await deps.writeBinary(`images/${file}`, bytes);
      manifest.images[safeSlot] = { file, ext, sourceUrl: imageUrl };
      return true;
    } catch (err) {
      warn(`[scrape] Failed image slot "${safeSlot}": ${(err as Error).message}`);
      return false;
    }
  };

  // 1. Consoles (EN + DE specs + product photography)
  for (const product of targets.products) {
    try {
      const enHtml = await fetchHtml(product.enUrl);
      const en = extractProductPage(enHtml, product.enUrl);
      let deTitle = en.title;
      let deSpecs = en.specs;
      try {
        const deHtml = await fetchHtml(product.deUrl);
        const de = extractProductPage(deHtml, product.deUrl);
        if (de.title !== "") {
          deTitle = de.title;
        }
        if (de.specs.length > 0) {
          deSpecs = de.specs;
        }
      } catch (err) {
        warn(`[scrape] DE product fallback for "${product.key}": ${(err as Error).message}`);
      }

      manifest.products[product.key] = {
        slot: product.slot,
        enUrl: product.enUrl,
        deUrl: product.deUrl,
        enTitle: en.title,
        deTitle,
        enSpecs: en.specs,
        deSpecs,
      };
      await saveImageSlot(product.slot, en.imageUrl);
      if (product.key === "full-size" && en.imageUrl) {
        await saveImageSlot("hero", en.imageUrl);
      }
    } catch (err) {
      warn(`[scrape] Failed product "${product.key}": ${(err as Error).message}`);
    }
  }

  // 2. Network hardware image
  try {
    const netHtml = await fetchHtml(targets.networkUrl);
    const netProduct = extractProductPage(netHtml, targets.networkUrl);
    await saveImageSlot("network-switch", netProduct.imageUrl);
  } catch (err) {
    warn(`[scrape] Failed network slot: ${(err as Error).message}`);
  }

  // 3. MA University training image
  try {
    const uniHtml = await fetchHtml(targets.trainingUrl);
    const uniImg = extractFirstContentImage(uniHtml, targets.trainingUrl);
    await saveImageSlot("training-studio", uniImg);
  } catch (err) {
    warn(`[scrape] Failed training slot: ${(err as Error).message}`);
  }

  // 4. News articles (EN + optional DE)
  for (const article of targets.news) {
    const entry: ScrapedNewsEntry = {
      id: article.id,
      imageSlot: article.imageSlot,
    };
    let primaryImage: string | null = null;

    try {
      const enHtml = await fetchHtml(article.enUrl);
      const en = extractNewsPage(enHtml, article.enUrl);
      if (en.title !== "") {
        entry.en = {
          title: en.title,
          teaser: en.teaser,
          bodyHtml: en.bodyHtml,
          date: en.date,
          sourceUrl: article.enUrl,
        };
      }
      primaryImage = en.imageUrl;
    } catch (err) {
      warn(`[scrape] Failed EN news "${article.id}": ${(err as Error).message}`);
    }

    if (article.deUrl) {
      try {
        const deHtml = await fetchHtml(article.deUrl);
        const de = extractNewsPage(deHtml, article.deUrl);
        if (de.title !== "") {
          entry.de = {
            title: de.title,
            teaser: de.teaser,
            bodyHtml: de.bodyHtml,
            date: de.date,
            sourceUrl: article.deUrl,
          };
        }
        if (!primaryImage) {
          primaryImage = de.imageUrl;
        }
      } catch (err) {
        warn(`[scrape] Failed DE news "${article.id}": ${(err as Error).message}`);
      }
    }

    await saveImageSlot(article.imageSlot, primaryImage);
    if (entry.en || entry.de) {
      manifest.news.push(entry);
    }
  }

  await deps.writeJson("manifest.json", manifest);
  return manifest;
}
