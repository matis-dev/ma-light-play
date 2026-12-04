import { readFileSync, readdirSync, statSync } from "node:fs";
import { join } from "node:path";
import { describe, expect, it } from "vitest";

function collectFiles(dir: string, exts: string[]): string[] {
  const results: string[] = [];
  for (const entry of readdirSync(dir)) {
    const full = join(dir, entry);
    const stat = statSync(full);
    if (stat.isDirectory()) {
      results.push(...collectFiles(full, exts));
    } else if (exts.some((ext) => full.endsWith(ext))) {
      results.push(full);
    }
  }
  return results;
}

describe("Fluid template and stylesheet security & privacy invariants", () => {
  const themeRoot = join(process.cwd(), "packages/ma_lighting_theme");
  const templates = collectFiles(themeRoot, [".html"]);
  const styles = collectFiles(themeRoot, [".css"]);

  it("never uses f:format.raw in any Fluid template (prevents stored XSS from editor input)", () => {
    expect(templates.length).toBeGreaterThan(0);
    for (const file of templates) {
      const content = readFileSync(file, "utf8");
      expect(content, `Unsafe f:format.raw found in ${file}`).not.toMatch(/f:format\.raw\b/);
    }
  });

  it("never references external CDN fonts, Material Symbols, or temporary Google AIDA URLs", () => {
    for (const file of [...templates, ...styles]) {
      const content = readFileSync(file, "utf8");
      expect(content, `External Google Fonts URL found in ${file}`).not.toMatch(
        /fonts\.googleapis\.com|fonts\.gstatic\.com/i,
      );
      expect(content, `Temporary Stitch AIDA image URL found in ${file}`).not.toMatch(
        /lh3\.googleusercontent\.com/i,
      );
      expect(content, `CDN Tailwind script found in ${file}`).not.toMatch(/cdn\.tailwindcss\.com/i);
    }
  });
});
