import { defineConfig } from "vitest/config";

export default defineConfig({
  test: {
    environment: "jsdom",
    globals: true,
    include: ["tests/unit/**/*.spec.ts"],
    coverage: {
      provider: "v8",
      include: [
        "packages/ma_lighting_theme/Resources/Private/TypeScript/**/*.ts",
        "scripts/lib/**/*.ts",
      ],
      exclude: ["packages/ma_lighting_theme/Resources/Private/TypeScript/Main.entry.ts"],
      thresholds: {
        branches: 90,
        functions: 90,
        lines: 90,
      },
    },
  },
});
