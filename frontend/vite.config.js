import { defineConfig, loadEnv } from 'vite'
import vue from '@vitejs/plugin-vue'
import vuetify from 'vite-plugin-vuetify'
import { fileURLToPath, URL } from 'node:url'

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), '')
  const usePolling =
    (process.env.VITE_USE_POLLING ?? env.VITE_USE_POLLING) === 'true' ||
    process.env.CHOKIDAR_USEPOLLING === 'true'
  const pollingInterval =
    Number(process.env.VITE_POLLING_INTERVAL ?? env.VITE_POLLING_INTERVAL) || 300

  return {
    plugins: [
      vue(),
      vuetify({ autoImport: true }),
    ],
    resolve: {
      alias: {
        '@': fileURLToPath(new URL('./src', import.meta.url)),
      },
    },
    server: {
      host: '0.0.0.0',
      port: 5173,
      ...(usePolling
        ? {
            watch: {
              usePolling: true,
              interval: pollingInterval,
            },
          }
        : {}),
    },
  }
})
