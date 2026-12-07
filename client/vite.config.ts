import { fileURLToPath, URL } from 'node:url'

import { defineConfig, loadEnv } from 'vite'
import vue from '@vitejs/plugin-vue'
import vueDevTools from 'vite-plugin-vue-devtools'

// https://vite.dev/config/
export default defineConfig(({ mode }) => {
  // VITE_API_TARGET points the dev server to another API, such as the one in the VPS; without it, the local one.
  const apiTarget = loadEnv(mode, process.cwd(), '').VITE_API_TARGET || 'http://localhost:8000'

  return {
    plugins: [vue(), vueDevTools()],
    resolve: {
      alias: {
        '@': fileURLToPath(new URL('./src', import.meta.url)),
      },
    },
    server: {
      // The API has no CORS: in development the browser talks to Vite, which forwards /api.
      proxy: {
        '/api': { target: apiTarget, changeOrigin: true },
      },
    },
  }
})
