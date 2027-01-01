import { defineConfig } from "vite";
import vue from "@vitejs/plugin-vue";
import tailwindcss from "@tailwindcss/vite";
export default defineConfig({
  plugins: [vue(), tailwindcss()],
  base: "/build/",
  build: {
    copyPublicDir: false,
    manifest: "manifest.json",
    emptyOutDir: true,
    outDir: "public/build",
    rollupOptions: {
      input: "resources/js/app.ts",
      output: {
        entryFileNames: "app-[hash].js",
        assetFileNames: "assets/[name]-[hash][extname]",
      },
    },
  },
});
