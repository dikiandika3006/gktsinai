import path from 'node:path'
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

// SPA Keuangan dibuka di /keuangan (routes/web.php menyajikan index.html dengan cek login & akses);
// aset hasil build di public/keuangan-app (beda nama supaya Apache tidak menyajikan /keuangan langsung tanpa cek login).
// Uji lokal: `npm run build` lalu buka http://gktsinai.test/keuangan (login lewat /admin).
export default defineConfig({
  base: '/keuangan-app/',
  plugins: [react(), tailwindcss()],
  resolve: {
    alias: {
      '@': path.resolve(import.meta.dirname, './src'),
    },
  },
  build: {
    outDir: '../public/keuangan-app',
    emptyOutDir: true,
  },
})
