import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

// The Laravel API. Override with API_URL=http://host:port npm run dev
const api = process.env.API_URL || 'http://127.0.0.1:8000';

export default defineConfig(({ command }) => ({
  plugins: [react(), tailwindcss()],
  // The production build is served by Laravel from public/spa.
  base: command === 'build' ? '/spa/' : '/',
  build: {
    outDir: '../api/public/spa',
    emptyOutDir: true,
    chunkSizeWarningLimit: 700,
  },
  server: {
    port: 5173,
    strictPort: true,
    // Same-origin in development, so session and CSRF cookies just work.
    proxy: {
      '/api': api,
      '/sanctum': api,
      '/media': api,
    },
  },
}));
