<script setup lang="ts">
import type { CommandPaletteGroup, CommandPaletteItem, DropdownMenuItem, NavigationMenuItem } from '@nuxt/ui'
import flagUk from '~/assets/img/united-kingdom.png'
import flagVietnam from '~/assets/img/vietnam.png'
import type { TeamSlug } from '~/utils/sidebarItems'
import {
  createTeamLinksMap,
  getBreadcrumbItems,
  getInternalTeamSwitcherOrder,
  getTeamIntroPath,
  getTeamSlugForRoute,
  resolveSidebarTeamSlugForRoute,
  TEAM_META
} from '~/utils/sidebarItems'
import { useTranslation } from 'i18next-vue'

const route = useRoute()
const router = useRouter()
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
  if (isOpen) (document.activeElement as HTMLElement | null)?.blur()
})

function makeTeam(slug: TeamSlug) {
  const meta = TEAM_META[slug]
  return {
    slug,
    labelKey: meta.labelKey,
    icon: meta.icon,
    to: meta.introPath
  }
}

const selectedTeam = useState('selectedTeam', () => makeTeam(resolveSidebarTeamSlugForRoute(route.path)))
const isHomeSelected = computed(() => selectedTeam.value.slug === 'overview')

const switcherTeams = computed(() =>
  getInternalTeamSwitcherOrder().map(slug => makeTeam(slug))
)

const subsystemMenuItems = computed<DropdownMenuItem[]>(() =>
  switcherTeams.value.map((team) => {
    const isSelected = selectedTeam.value.slug === team.slug
    return {
      label: t(team.labelKey),
      icon: team.icon,
      type: 'checkbox',
      checked: isSelected,
      onSelect() {
        selectedTeam.value = team
        router.push(team.to)
      }
    }
  })
)

const teamLinksMap = computed(() => createTeamLinksMap(
  t,
  () => {
    open.value = false
  },
  auth.access.value.modules
))
const teamLinksMapStatic = computed(() => createTeamLinksMap(t, undefined, auth.access.value.modules))

watch(() => route.path, (path) => {
  if (path.startsWith('/account-settings')) return
  const slug = getTeamSlugForRoute(path)
  if (selectedTeam.value.slug !== slug) {
    selectedTeam.value = makeTeam(slug)
  }
}, { immediate: true })

const currentLinksInternal = computed<NavigationMenuItem[]>(() => {
  if (isHomeSelected.value) return []
  return teamLinksMap.value[selectedTeam.value.slug] ?? []
})

function getOpenGroupForPath(path: string, links: NavigationMenuItem[]): string | undefined {
  for (const item of links) {
    if (!item.children?.length || typeof item.value !== 'string') continue
    const hasMatch = (item.children as NavigationMenuItem[]).some((child) => {
      const to = typeof child.to === 'string' ? child.to : undefined
      return !!to && (path === to || path.startsWith(`${to}/`))
    })
    if (hasMatch) return item.value
  }
  return undefined
}

/** Mọi nhóm mở sẵn; chỉ nhớ nhóm người dùng tự đóng. */
const closedGroups = ref<string[]>([])
const openGroups = computed<string[]>({
  get: () => groupValues.value.filter(value => !closedGroups.value.includes(value)),
  set: (opened) => {
    closedGroups.value = groupValues.value.filter(value => !opened.includes(value))
  }
})
const groupValues = computed(() => currentLinksInternal.value.flatMap(item =>
  item.children?.length && typeof item.value === 'string' ? [item.value] : []
))

watch(() => route.path, (path) => {
  const current = getOpenGroupForPath(path, currentLinksInternal.value)
  closedGroups.value = closedGroups.value.filter(value => value !== current)
})

const currentLinks = computed<NavigationMenuItem[]>(() => currentLinksInternal.value)

const breadcrumbItems = computed(() => {
  if (route.path.startsWith('/account-settings')) {
    return [
      {
        label: t(selectedTeam.value.labelKey),
        to: getTeamIntroPath(selectedTeam.value.slug)
      },
      { label: t('team.accountSettings'), to: TEAM_META.account_settings.introPath }
    ]
  }
  return getBreadcrumbItems(route.path, teamLinksMapStatic.value, t)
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

const groups = computed<CommandPaletteGroup[]>(() => [
  { id: 'links', label: t('commandPalette.goTo'), items: buildCommandItems(currentLinks.value) }
])
</script>

<template>
  <UDashboardGroup unit="rem">
    <UDashboardSidebar
      id="internal"
      v-model:open="open"
      :default-size="17.5"
      :min-size="17.5"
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
          <SidebarLogo :collapsed="collapsed" />
        </div>
      </template>

      <template #default="{ collapsed }">
        <UDropdownMenu
          :portal="'body'"
          :items="subsystemMenuItems"
          :content="{ align: 'start', collisionPadding: 12, side: 'bottom' }"
          :ui="{ content: collapsed ? 'min-w-48 w-48' : 'min-w-56 w-(--reka-dropdown-menu-trigger-width)' }"
        >
          <button
            type="button"
            class="sidebar-subsystem"
            :class="collapsed && 'sidebar-subsystem--collapsed'"
            :aria-label="`${t('sidebar.switchSubsystem')}: ${t(selectedTeam.labelKey)}`"
          >
            <span class="sidebar-subsystem__icon">
              <UIcon :name="selectedTeam.icon" class="size-4" />
            </span>
            <template v-if="!collapsed">
              <span class="sidebar-subsystem__label">{{ t(selectedTeam.labelKey) }}</span>
              <UIcon name="i-lucide-chevrons-up-down" class="size-4 shrink-0 text-dimmed" />
            </template>
          </button>
        </UDropdownMenu>

        <UDashboardSearchButton :collapsed="collapsed" class="dashboard-search-btn" />

        <p
          v-if="isHomeSelected"
          class="sidebar-nav-hint transition-opacity"
          :class="collapsed ? 'opacity-0 pointer-events-none' : 'opacity-100'"
        >
          {{ t('sidebar.pickSubsystem') }}
        </p>

        <UNavigationMenu
          v-else
          v-model="openGroups"
          :collapsed="collapsed"
          :items="currentLinks"
          orientation="vertical"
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
