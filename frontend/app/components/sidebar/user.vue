<script setup lang="ts">
import type { DropdownMenuItem } from '@nuxt/ui'
import { useTranslation } from 'i18next-vue'
import { resolveImageDisplaySrc } from '~/utils/image'
import { getApiErrorDisplay } from '~/utils/response'
import type { LoginSystemCode } from '~/composables/useAuth'
import { resolveLoginRedirectUrl } from '~/composables/useAuth'

defineProps<{
  collapsed?: boolean
}>()

const auth = useAuth()
const toast = useToast()
const colorMode = useColorMode()
const loadingLogout = ref(false)
const switchingSystem = ref(false)
const { t } = useTranslation()

const ui = (useAppConfig() as { ui: { colors: { primary: string, neutral: string } } }).ui

const colors = ['red', 'orange', 'amber', 'yellow', 'lime', 'green', 'emerald', 'teal', 'cyan', 'sky', 'blue', 'indigo', 'violet', 'purple', 'fuchsia', 'pink', 'rose']
const neutrals = ['slate', 'gray', 'zinc', 'neutral', 'stone']

const systemAccess = computed(() => auth.user.value?.system_access ?? {
  boffice: false,
  portal: false,
  procurement: false,
  admin: false,
  hris: false
})

/** Hiện nút khi user có ≥ 2 hệ thống — quay về màn chọn trên gateway. */
const canSwitchSystem = computed(() => {
  const codes: LoginSystemCode[] = ['boffice', 'portal', 'procurement', 'admin', 'hris']
  return codes.filter(code => systemAccess.value[code]).length > 1
})

const user = computed(() => {
  const me = auth.user.value
  const displayName = me?.name || me?.username || ''
  const avatarSrc = resolveImageDisplaySrc(me?.profile ?? null)

  return {
    name: displayName,
    meta: me?.job_position_name || me?.email || '',
    avatar: avatarSrc
      ? { src: avatarSrc, alt: displayName }
      : { alt: displayName }
  }
})

async function handleLogout() {
  if (loadingLogout.value) return
  loadingLogout.value = true
  try {
    const res = await auth.logoutToLogin()
    if (res?.message) toast.add({ title: res.message, color: 'success', icon: 'i-lucide-circle-check' })
  } catch (error: unknown) {
    const message = getApiErrorDisplay(error)
    if (message) toast.add({ title: message, color: 'error', icon: 'i-lucide-circle-alert' })
    loadingLogout.value = false
  }
}

async function handleSwitchSystem() {
  if (switchingSystem.value) return
  switchingSystem.value = true
  try {
    // Huỷ phiên app + xoá last_app, giữ gateway → mở lại URL hệ thống cũ sẽ về màn chọn.
    await auth.leaveAppForSystemSwitch()

    const path = '/login?select=1'
    const loginUrl = resolveLoginRedirectUrl(path)
    if (loginUrl) {
      window.location.href = loginUrl
      return
    }
    await navigateTo(path)
  } catch (error: unknown) {
    toast.add({
      title: getApiErrorDisplay(error) || t('sidebar.userMenu.switchFailed'),
      color: 'error',
      icon: 'i-lucide-circle-alert'
    })
    switchingSystem.value = false
  }
}

const items = computed<DropdownMenuItem[][]>(() => {
  const groups: DropdownMenuItem[][] = [[{
    label: t('accountSettings.pageTitle'),
    icon: 'i-lucide-user',
    to: '/account-settings'
  }], [{
    label: t('sidebar.userMenu.theme'),
    icon: 'i-lucide-palette',
    children: [{
      label: t('sidebar.userMenu.primary'),
      slot: 'chip',
      chip: ui.colors.primary,
      content: { align: 'center', collisionPadding: 16 },
      children: colors.map(color => ({
        label: color,
        chip: color,
        slot: 'chip',
        checked: ui.colors.primary === color,
        type: 'checkbox',
        onSelect(e: Event) {
          e.preventDefault()
          ui.colors.primary = color
        }
      }))
    }, {
      label: t('sidebar.userMenu.neutral'),
      slot: 'chip',
      chip: ui.colors.neutral === 'neutral' ? 'old-neutral' : ui.colors.neutral,
      content: { align: 'end', collisionPadding: 16 },
      children: neutrals.map(color => ({
        label: color,
        chip: color === 'neutral' ? 'old-neutral' : color,
        slot: 'chip',
        type: 'checkbox',
        checked: ui.colors.neutral === color,
        onSelect(e: Event) {
          e.preventDefault()
          ui.colors.neutral = color
        }
      }))
    }]
  }, {
    label: t('sidebar.userMenu.appearance'),
    icon: 'i-lucide-contrast',
    children: [{
      label: t('sidebar.userMenu.light'),
      icon: 'i-lucide-sun',
      type: 'checkbox',
      checked: colorMode.value === 'light',
      onSelect() {
        colorMode.preference = 'light'
      }
    }, {
      label: t('sidebar.userMenu.dark'),
      icon: 'i-lucide-moon',
      type: 'checkbox',
      checked: colorMode.value === 'dark',
      onSelect() {
        colorMode.preference = 'dark'
      }
    }]
  }]]

  if (canSwitchSystem.value) {
    const appearanceGroup = groups[1]
    if (appearanceGroup) {
      appearanceGroup.push({
        label: switchingSystem.value
          ? t('sidebar.userMenu.switchingSystem')
          : t('sidebar.userMenu.switchSystem'),
        icon: 'i-lucide-app-window',
        disabled: switchingSystem.value,
        onSelect(e: Event) {
          e.preventDefault()
          void handleSwitchSystem()
        }
      })
    }
  }

  groups.push([{
    label: loadingLogout.value ? t('sidebar.userMenu.loggingOut') : t('sidebar.userMenu.logout'),
    icon: 'i-lucide-log-out',
    disabled: loadingLogout.value,
    onSelect: async () => {
      await handleLogout()
    }
  }])

  return groups
})
</script>

<template>
  <div class="sidebar-footer-user">
    <UDropdownMenu
      arrow
      :portal="'body'"
      :items="items"
      :content="{ align: 'start', collisionPadding: 12, side: 'top' }"
      :ui="{ content: collapsed ? 'min-w-48 w-48' : 'min-w-56' }"
    >
      <UButton
        :aria-label="user.name"
        color="neutral"
        variant="ghost"
        block
        :square="collapsed"
        class="sidebar-footer-user__trigger"
      >
        <UAvatar v-bind="user.avatar" :size="collapsed ? 'xs' : 'md'" />
        <template v-if="!collapsed">
          <span class="min-w-0 flex-1 text-start">
            <span class="sidebar-footer-user__name">{{ user.name }}</span>
            <span v-if="user.meta" class="sidebar-footer-user__meta">{{ user.meta }}</span>
          </span>
          <UIcon name="i-lucide-chevrons-up-down" class="size-4 shrink-0 text-dimmed" />
        </template>
      </UButton>

      <template #chip-leading="{ item }">
        <div class="inline-flex items-center justify-center shrink-0 size-5">
          <span
            class="rounded-full ring ring-bg bg-(--chip-light) dark:bg-(--chip-dark) size-2"
            :style="{
              '--chip-light': `var(--color-${(item as { chip: string }).chip}-500)`,
              '--chip-dark': `var(--color-${(item as { chip: string }).chip}-400)`
            }"
          />
        </div>
      </template>
    </UDropdownMenu>
  </div>
</template>
