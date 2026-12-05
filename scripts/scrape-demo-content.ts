import { mkdir, writeFile } from "node:fs/promises";
import { dirname, join, resolve } from "node:path";
import { runScrape } from "./lib/demoScraper.ts";

const outputRoot = resolve(process.cwd(), "var", "demo-import");

async function main(): Promise<void> {
  await mkdir(join(outputRoot, "images"), { recursive: true });

  const manifest = await runScrape({
    writeBinary: async (relativePath, bytes) => {
      const target = join(outputRoot, relativePath);
      await mkdir(dirname(target), { recursive: true });
      await writeFile(target, bytes);
    },
    writeJson: async (relativePath, payload) => {
      const target = join(outputRoot, relativePath);
      await mkdir(dirname(target), { recursive: true });
      await writeFile(target, `${JSON.stringify(payload, null, 2)}\n`, "utf8");
    },
  });

  const imageCount = Object.keys(manifest.images).length;
  const productCount = Object.keys(manifest.products).length;
  console.log(
    `DEMO_SCRAPE_OK images=${imageCount} products=${productCount} news=${manifest.news.length} out=var/demo-import/manifest.json`,
  );
}

main().catch((err: unknown) => {
  console.error("DEMO_SCRAPE_FAILED:", err instanceof Error ? err.message : String(err));
  process.exitCode = 1;
});
