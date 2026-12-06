import { fileURLToPath } from "node:url";
import { chromium } from "@playwright/test";

const source = new URL("./og-default.html", import.meta.url);
const target = fileURLToPath(
  new URL(
    "../../packages/ma_lighting_theme/Resources/Public/Images/og-default.png",
    import.meta.url,
  ),
);

const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1200, height: 630 } });
await page.goto(source.href, { waitUntil: "networkidle" });
await page.evaluate(() => document.fonts.ready);
await page.screenshot({ path: target, type: "png" });
await browser.close();
console.log(`wrote ${target}`);
