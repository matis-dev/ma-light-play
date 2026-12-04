import tailwindcss from "@tailwindcss/vite";
import { defineConfig } from "vite";
import typo3 from "vite-plugin-typo3";

export default defineConfig({
  plugins: [tailwindcss(), typo3()],
  resolve: {
    preserveSymlinks: true,
  },
  build: {
    manifest: true,
    outDir: "packages/ma_lighting_theme/Resources/Public/Vite",
    emptyOutDir: true,
  },
  server: {
    host: "0.0.0.0",
    port: 5173,
    strictPort: true,
    cors: {
      origin: "http://localhost:8080",
    },
  },
});
