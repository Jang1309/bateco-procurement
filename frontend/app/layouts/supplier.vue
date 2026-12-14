<script setup lang="ts">
import type { CommandPaletteGroup, CommandPaletteItem, NavigationMenuItem } from '@nuxt/ui'
import logoBateco from '~/assets/img/logo-circle.png'
import flagUk from '~/assets/img/united-kingdom.png'
import flagVietnam from '~/assets/img/vietnam.png'
import { createSupplierLinks, getSupplierBreadcrumbItems } from '~/utils/sidebarItems'
import { SUPPLIER_PENDING_QUOTATIONS_KEY, useQuotationManagement } from '~/composables/useQuotationManagement'
import { useTranslation } from 'i18next-vue'

const route = useRoute()
const open = ref(false)
const auth = useAuth()
const { language, languageCookie } = useAppLanguage()
const { modeSwitch, applyModeSwitch } = useAppColorModePreference()
const { t } = useTranslation()
const languageFlagSrc = computed(() =>
  language.value === 'en' ? flagUk : flagVietnam
)

const languageMenuItems = computed(() => [[
  {
    label: t('language.vietnamese'),
    icon: language.value === 'vi' ? 'i-lucide-check' : 'i-lucide-languages',
    onSelect: () => { void setLanguage('vi') }
  },
  {
    label: t('language.english'),
    icon: language.value === 'en' ? 'i-lucide-check' : 'i-lucide-languages',
    onSelect: () => { void setLanguage('en') }
  }
]])

async function setLanguage(next: 'vi' | 'en', syncRemote = true) {
  if (language.value === next && languageCookie.value === next && !syncRemote) return
  language.value = next
  languageCookie.value = next
  if (syncRemote && auth.isLoggedIn.value && auth.user.value) {
    try {
      await auth.updateLanguage(next)
    } catch {

    }
  }
}

async function setModeSwitch(next: boolean, syncRemote = true) {
  if (modeSwitch.value === next && !syncRemote) return
  applyModeSwitch(next)
  if (syncRemote && auth.isLoggedIn.value && auth.user.value) {
    try {
      await auth.updateModeSwitch(next)
    } catch {

    }
  }
}

watch(
  () => auth.user.value,
  (u) => {
    if (!u) return
    if (u.language) {
      const nextLang = typeof u.language === 'string' && u.language.toLowerCase() === 'en' ? 'en' : 'vi'
      void setLanguage(nextLang, false)
    }
    if (typeof u.mode_switch === 'boolean') {
      void setModeSwitch(u.mode_switch, false)
    }
  },
  { immediate: true }
)

watch(
  () => useColorMode().value,
  (value) => {
    const next = value !== 'dark'
    if (modeSwitch.value === next) return
    void setModeSwitch(next, Boolean(auth.isLoggedIn.value && auth.user.value))
  }
)

watch(open, (isOpen) => {
  if (isOpen) {
    (document.activeElement as HTMLElement | null)?.blur()
  }
})

const quotationApi = useQuotationManagement()
// Quotations waiting for the supplier: new requests and ones returned for correction.
const { data: pendingQuotations } = useAsyncData(SUPPLIER_PENDING_QUOTATIONS_KEY, async () => {
  const totals = await Promise.all(['pending_response', 'returned'].map(status =>
    quotationApi.listQuotations({ status, page: 1, per_page: 1 })
      .then(res => res.data?.pagination?.total ?? 0)
      .catch(() => 0)
  ))
  return totals.reduce((sum, n) => sum + n, 0)
}, { server: false, default: () => 0, watch: [() => route.path] })

const links = computed(() => createSupplierLinks(t, () => {
  open.value = false
}, pendingQuotations.value))
const linksStatic = computed(() => createSupplierLinks(t))
const hasGroupedLinks = computed(() =>
  links.value.some(item => Array.isArray(item.children) && item.children.length > 0)
)

function getOpenGroupForPath(path: string, items: NavigationMenuItem[]): string | undefined {
  for (const item of items) {
    if (!item.children?.length || typeof item.value !== 'string') continue
    const hasMatch = (item.children as NavigationMenuItem[]).some((child) => {
      const to = typeof child.to === 'string' ? child.to : undefined
      return !!to && (path === to || path.startsWith(`${to}/`))
    })
    if (hasMatch) return item.value
  }
  return undefined
}

const openGroup = ref<string | undefined>(
  getOpenGroupForPath(route.path, linksStatic.value)
)

watch(() => route.path, (path) => {
  openGroup.value = getOpenGroupForPath(path, links.value)
})

const breadcrumbItems = computed(() => {
  if (route.path.startsWith('/account-settings')) {
    return [
      { label: t('supplier.portalTitle'), to: '/supplier' },
      { label: t('team.accountSettings'), to: '/account-settings' }
    ]
  }
  return getSupplierBreadcrumbItems(route.path, linksStatic.value)
})

function buildCommandItems(items: NavigationMenuItem[]): CommandPaletteItem[] {
  return items.flatMap((item): CommandPaletteItem[] => {
    if (item.children?.length) {
      const children = buildCommandItems(item.children as NavigationMenuItem[])
      if (!children.length) return []
      return [{ label: item.label ?? '', icon: item.icon, children }]
    }
    return [{
      label: item.label ?? '',
      icon: item.icon,
      to: typeof item.to === 'string' ? item.to : undefined
    }]
  })
}

function findActiveParent(
  items: CommandPaletteItem[],
  path: string
): CommandPaletteItem | null {
  for (const item of items) {
    if (!item.children?.length) continue
    const matched = item.children.some(
      child => typeof child.to === 'string' && (path === child.to || path.startsWith(child.to + '/'))
    )
    if (matched) return item
    const nested = findActiveParent(item.children, path)
    if (nested) return nested
  }
  return null
}

const groups = computed<CommandPaletteGroup[]>(() => {
  const allItems = buildCommandItems(links.value)
  const activeParent = findActiveParent(allItems, route.path)

  if (activeParent?.children?.length) {
    return [
      { id: 'active-group', label: activeParent.label, items: activeParent.children },
      { id: 'links', label: t('common.all'), items: allItems }
    ]
  }

  return [{ id: 'links', label: t('commandPalette.goTo'), items: allItems }]
})
</script>

<template>
  <UDashboardGroup unit="rem">
    <UDashboardSidebar
      id="default"
      v-model:open="open"
      collapsible
      resizable
      class="dashboard-sidebar"
      :ui="{
        header: 'dashboard-sidebar__header',
        body: 'dashboard-sidebar__body',
        footer: 'dashboard-sidebar__footer'
      }"
    >
      <template #header="{ collapsed }">
        <div class="dashboard-brand" :class="collapsed && 'dashboard-brand--collapsed'">
          <div class="dashboard-brand__logo">
            <img :src="logoBateco" :alt="t('supplier.portalTitle')">
          </div>
          <div v-if="!collapsed" class="dashboard-brand__text">
            <div class="dashboard-brand__title-row">
              <p class="dashboard-brand__title">
                {{ t('supplier.portalTitle') }}
              </p>
              <span class="dashboard-brand__status" aria-hidden="true" />
            </div>
            <p class="dashboard-brand__subtitle">
              {{ t('supplier.portalSubtitle') }}
            </p>
          </div>
        </div>
      </template>

      <template #default="{ collapsed }">
        <UDashboardSearchButton :collapsed="collapsed" class="dashboard-search-btn" />

        <div class="sidebar-nav-divider" aria-hidden="true" />

        <UNavigationMenu
          v-if="hasGroupedLinks"
          v-model="openGroup"
          :collapsed="collapsed"
          :items="links"
          orientation="vertical"
          type="single"
          color="primary"
          variant="pill"
          highlight
          class="dashboard-nav"
          :unmount-on-hide="false"
          tooltip
          popover
        >
          <template #item-label="{ item }">
            <SidebarOverflowTooltip :text="item.label || ''" />
          </template>
        </UNavigationMenu>

        <UNavigationMenu
          v-else
          :collapsed="collapsed"
          :items="links"
          orientation="vertical"
          color="primary"
          variant="pill"
          highlight
          class="dashboard-nav"
          tooltip
          popover
        >
          <template #item-label="{ item }">
            <SidebarOverflowTooltip :text="item.label || ''" />
          </template>
        </UNavigationMenu>
      </template>

      <template #footer="{ collapsed }">
        <SidebarUser :collapsed="collapsed" />
      </template>
    </UDashboardSidebar>

    <UDashboardSearch :groups="groups" />

    <UDashboardPanel class="dashboard-main">
      <template #header>
        <UDashboardNavbar class="dashboard-navbar">
          <template #leading>
            <div class="dashboard-navbar__leading">
              <UDashboardSidebarCollapse class="dashboard-navbar__collapse" />
              <UBreadcrumb
                :items="breadcrumbItems"
                class="dashboard-navbar__breadcrumb text-sm"
              />
            </div>
          </template>
          <template #right>
            <div class="dashboard-navbar__right">
              <UDropdownMenu
                arrow
                :portal="'body'"
                :items="languageMenuItems"
                :content="{ align: 'end', collisionPadding: 12 }"
                :ui="{ content: 'min-w-40' }"
              >
                <img
                  :src="languageFlagSrc"
                  :alt="language === 'vi' ? 'Tiếng Việt' : 'English'"
                  class="size-6 cursor-pointer rounded-sm object-cover"
                >
              </UDropdownMenu>
            </div>
          </template>
        </UDashboardNavbar>
      </template>

      <template #body>
        <slot />
      </template>
    </UDashboardPanel>
  </UDashboardGroup>
</template>
