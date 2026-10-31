import { watch } from 'vue'
import I18NextVue from 'i18next-vue'
import { useAppLanguage } from '~/composables/useAppLanguage'
import { setupI18next } from '~/utils/i18n'

export default defineNuxtPlugin({
  name: 'i18next',
  enforce: 'pre',
  async setup(nuxtApp) {
    const { language } = useAppLanguage()
    const i18next = await setupI18next(language.value)

    nuxtApp.vueApp.use(I18NextVue, { i18next })

    watch(
      language,
      async (lng) => {
        await i18next.changeLanguage(lng)
      },
      { immediate: false }
    )
  }
})
