<script setup lang="ts">
import * as z from 'zod'
import type { FormSubmitEvent } from '@nuxt/ui'
import { vi, en } from '@nuxt/ui/locale'
import { useTranslation } from 'i18next-vue'
import { getApiFieldErrors, getApiErrorDisplay } from '~/utils/response'

const MUST_CHANGE_PASSWORD_FORM_ID = 'must-change-password-form'

const colorMode = useColorMode()
const { language } = useAppLanguage()
const auth = useAuth()
const toast = useToast()
const { t } = useTranslation()

const color = computed(() => colorMode.value === 'dark' ? '#1b1718' : 'white')

const nuxtUiLocale = computed(() => language.value === 'en' ? en : vi)

const toaster = { position: 'top-left' as const }

const mustChangePasswordLoading = ref(false)
const mustChangePasswordFormRef = ref<{ setErrors: (errors: Array<{ name: string, message: string }>) => void } | null>(null)

const mustChangePasswordSchema = z.object({
  current_password: z.string().optional(),
  new_password: z.string().optional(),
  new_password_confirmation: z.string().optional()
})
type MustChangePasswordSchema = z.output<typeof mustChangePasswordSchema>

const mustChangePasswordState = reactive({
  current_password: '',
  new_password: '',
  new_password_confirmation: ''
})

const mustChangePasswordModalOpen = ref(false)

watch(() => auth.requiresPasswordChange.value, (required) => {
  mustChangePasswordModalOpen.value = required
  if (!required) {
    Object.assign(mustChangePasswordState, {
      current_password: '',
      new_password: '',
      new_password_confirmation: ''
    })
    mustChangePasswordFormRef.value?.setErrors([])
  }
}, { immediate: true })

watch(mustChangePasswordModalOpen, (open) => {
  if (!open && auth.requiresPasswordChange.value) {
    void onMustChangePasswordLogout()
  }
})

async function onMustChangePasswordSubmit(event: FormSubmitEvent<MustChangePasswordSchema>) {
  mustChangePasswordLoading.value = true
  mustChangePasswordFormRef.value?.setErrors([])

  try {
    const res = await auth.changePassword({
      current_password: event.data.current_password ?? '',
      new_password: event.data.new_password ?? '',
      new_password_confirmation: event.data.new_password_confirmation ?? ''
    })

    toast.add({
      title: res.message,
      color: 'success',
      icon: 'i-lucide-circle-check'
    })
  } catch (error: unknown) {
    const fieldErrors = getApiFieldErrors(error)
    if (fieldErrors.length) {
      mustChangePasswordFormRef.value?.setErrors(fieldErrors)
    } else {
      toast.add({
        title: getApiErrorDisplay(error),
        color: 'error',
        icon: 'i-lucide-circle-alert'
      })
    }
  } finally {
    mustChangePasswordLoading.value = false
  }
}

async function onMustChangePasswordLogout() {
  await auth.logoutToLogin()
}

useHead(() => ({
  meta: [
    { charset: 'utf-8' },
    { name: 'viewport', content: 'width=device-width, initial-scale=1' },
    { key: 'theme-color', name: 'theme-color', content: color.value }
  ],
  link: [
    { rel: 'icon', href: '/favicon.ico?v=2' }
  ],
  htmlAttrs: {
    lang: language.value === 'en' ? 'en' : 'vi'
  }
}))
</script>

<template>
  <UApp :locale="nuxtUiLocale" :toaster="toaster">
    <NuxtLoadingIndicator />

    <NuxtLayout>
      <NuxtPage />
    </NuxtLayout>

    <ClientOnly>
      <CommonModal
        v-model:open="mustChangePasswordModalOpen"
        size="sm"
        :title="t('auth.mustChangePasswordTitle')"
        :dismissible="false"
      >
        <template #body>
          <UAlert
            color="info"
            variant="subtle"
            icon="i-lucide-key-round"
            :description="t('auth.mustChangePasswordHint')"
          />

          <UForm
            :id="MUST_CHANGE_PASSWORD_FORM_ID"
            ref="mustChangePasswordFormRef"
            :schema="mustChangePasswordSchema"
            :state="mustChangePasswordState"
            class="mt-4 space-y-4"
            @submit="onMustChangePasswordSubmit"
          >
            <UFormField name="current_password" :label="t('accountSettings.security.password.current')" required>
              <UInput
                v-model="mustChangePasswordState.current_password"
                type="password"
                class="w-full"
                :ui="{ root: 'w-full' }"
                icon="i-lucide-lock"
                autocomplete="current-password"
                :disabled="mustChangePasswordLoading"
              />
            </UFormField>

            <UFormField name="new_password" :label="t('auth.newPassword')" required>
              <UInput
                v-model="mustChangePasswordState.new_password"
                type="password"
                class="w-full"
                :ui="{ root: 'w-full' }"
                icon="i-lucide-key-round"
                :placeholder="t('auth.passwordMinChars')"
                autocomplete="new-password"
                :disabled="mustChangePasswordLoading"
              />
            </UFormField>

            <UFormField name="new_password_confirmation" :label="t('accountSettings.security.password.confirm')" required>
              <UInput
                v-model="mustChangePasswordState.new_password_confirmation"
                type="password"
                class="w-full"
                :ui="{ root: 'w-full' }"
                icon="i-lucide-key-round"
                autocomplete="new-password"
                :disabled="mustChangePasswordLoading"
              />
            </UFormField>
          </UForm>
        </template>

        <template #footer>
          <UButton
            type="submit"
            color="primary"
            icon="i-lucide-save"
            :form="MUST_CHANGE_PASSWORD_FORM_ID"
            :loading="mustChangePasswordLoading"
            :disabled="mustChangePasswordLoading"
          >
            {{ t('accountSettings.security.password.submit') }}
          </UButton>
        </template>
      </CommonModal>
    </ClientOnly>
  </UApp>
</template>
