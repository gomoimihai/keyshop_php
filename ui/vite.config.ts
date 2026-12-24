import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vitest/config'

// For "npm run dev" on the host: the same paths that nginx.conf serves in the container.
const ui = `http://localhost:${process.env.UI_PORT ?? '5173'}`

export default defineConfig(({ mode }) => ({
  // The offline version may live in a subfolder, such as /keyshop_php/ on GitHub Pages.
  ...(mode === 'offline' && { base: './', build: { outDir: 'dist-offline' } }),
  plugins: [react(), tailwindcss()],
  server: {
    port: 5174,
    // "Show code" imports the PHP files from the folder above.
    fs: { allow: ['..'] },
    proxy: { '/api': ui, '/.well-known/mercure': ui },
  },
  test: { include: ['src/**/*.test.ts'] },
}))
