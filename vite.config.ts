import { svelte } from '@sveltejs/vite-plugin-svelte'
import { defineConfig } from 'vite'

// The manager page loads src/main.ts from here when MODXNOTES_DEV_URL is set (docker/README.md).
const port = 5173

export default defineConfig({
  plugins: [svelte()],
  publicDir: false,
  server: {
    port,
    strictPort: true,
    cors: true,
    origin: `http://localhost:${port}`,
  },
  build: {
    // Committed and packaged: the sites need no Node. CI checks it is the build of src/.
    outDir: 'assets/components/modxnotes/mgr',
    emptyOutDir: true,
    modulePreload: false,
    rollupOptions: {
      input: 'src/main.ts',
      output: {
        entryFileNames: 'main.js',
        assetFileNames: 'main[extname]',
      },
    },
  },
})
