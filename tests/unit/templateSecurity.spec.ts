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

describe("Support request form definition invariants", () => {
  const formYaml = readFileSync(
    join(
      process.cwd(),
      "packages/ma_lighting_theme/Resources/Private/Forms/SupportRequest.form.yaml",
    ),
    "utf8",
  );

  it("never saves uploaded customer files to the public fileadmin storage", () => {
    const mount = formYaml.match(/^\s*saveToFileMount:\s*'([^']+)'/m)?.[1];
    expect(mount, "FileUpload must declare an explicit saveToFileMount").toBe("2:/support/");
    expect(mount?.startsWith("1:")).toBe(false);
  });

  it("never emails a real malighting.com inbox from the demo form", () => {
    expect(formYaml).not.toMatch(/@malighting\.com/i);
    expect(formYaml).toMatch(/^\s*support@example\.com:/m);
  });

  it("restricts uploads to the live form's file types and excludes svg, html, and executables", () => {
    const block = formYaml.slice(
      formYaml.indexOf("allowedMimeTypes:"),
      formYaml.indexOf("validators:", formYaml.indexOf("allowedMimeTypes:")),
    );
    const mimeTypes = [...block.matchAll(/^\s*-\s*([a-z0-9.+/-]+)\s*$/gm)].map((m) => m[1] ?? "");
    expect(mimeTypes).toEqual([
      "application/pdf",
      "text/plain",
      "image/png",
      "image/jpeg",
      "application/xml",
      "text/xml",
      "application/gzip",
      "application/x-gzip",
      "application/zip",
      "application/x-zip-compressed",
      "application/x-7z-compressed",
    ]);
    expect(mimeTypes.some((type) => /svg|html|javascript|x-msdownload|x-sh|php/.test(type))).toBe(
      false,
    );
  });

  it("keeps a stateless honeypot that does not depend on an anonymous session", () => {
    expect(formYaml).toMatch(/identifier: website\n\s+type: Honeypot[\s\S]*?- identifier: Empty/);
  });
});
