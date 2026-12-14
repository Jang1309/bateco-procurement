export default defineNuxtPlugin({
  name: 'hide-vue-runtime',
  hooks: {
    'app:mounted'(app) {
      if (import.meta.dev) return

      // Vue puts the app (including its version) on the root element after mounting.
      const root = app._container
      if (root && Reflect.get(root, '__vue_app__') === app) {
        Reflect.deleteProperty(root, '__vue_app__')
      }
    }
  }
})
