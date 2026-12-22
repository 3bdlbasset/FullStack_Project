import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'
import { defineConfig, loadEnv } from 'vite'

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, '.', '')
  const apiUrl = env.VITE_API_URL || 'http://127.0.0.1:8000/api'
  let apiTarget = 'http://127.0.0.1:8000'

  try {
    apiTarget = new URL(apiUrl).origin
  } catch {
    // Relative API URLs use the local Laravel server in Vite development.
  }

  return {
    plugins: [react(), tailwindcss()],
    server: {
      proxy: {
        '/api': {
          target: apiTarget,
          changeOrigin: true,
        },
      },
    },
  }
})
