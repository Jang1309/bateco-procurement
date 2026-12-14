export default defineNuxtConfig({
  modules: [
    '@nuxt/eslint',
    '@nuxt/icon',
    '@nuxt/ui',
    '@vueuse/nuxt'
  ],

  devtools: {
    enabled: process.env.NODE_ENV === 'development'
  },

  css: ['~/assets/css/main.css'],

  runtimeConfig: {
    backendInternalUrl: process.env.AUTH_BACKEND_INTERNAL_URL || process.env.NUXT_PUBLIC_API_BASE,
    procurementBackendInternalUrl: process.env.PROCUREMENT_BACKEND_INTERNAL_URL || '',
    authCookieSecure: process.env.NUXT_AUTH_COOKIE_SECURE === 'true',

    public: {
      apiBase: process.env.NUXT_PUBLIC_API_BASE || '/api',
      authRefreshHttpOnly: process.env.NUXT_PUBLIC_AUTH_REFRESH_HTTPONLY === 'true',
      loginUrl: process.env.NUXT_PUBLIC_LOGIN_URL,
      procurementUrl: process.env.NUXT_PUBLIC_PROCUREMENT_URL,
      appCode: process.env.NUXT_PUBLIC_APP_CODE || 'procurement',
      ssoProcurementClientId: process.env.SSO_PROCUREMENT_CLIENT_ID || 'procurement-web'
    }
  },

  compatibilityDate: '2026-09-09',

  vite: {
    optimizeDeps: {
      include: [
        '@vue/devtools-core',
        '@vue/devtools-kit',
        'i18next',
        'i18next-vue',
        'ag-grid-community',
        'ag-grid-vue3',
        '@internationalized/date',
        'zod'
      ]
    }
  },

  eslint: {
    config: {
      stylistic: {
        commaDangle: 'never',
        braceStyle: '1tbs'
      }
    }
  }
})
