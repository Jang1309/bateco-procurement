type ApiFn = <T = unknown>(url: string, options?: Parameters<typeof $fetch>[1]) => Promise<T>

declare module '#app' {
  interface NuxtApp {
    $api: ApiFn
  }
}

declare module 'vue' {
  interface ComponentCustomProperties {
    $api: ApiFn
  }
}

export {}
