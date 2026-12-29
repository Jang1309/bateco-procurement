import type { NavigationMenuItem } from '@nuxt/ui'

export type TeamSlug
  = | 'overview'
    | 'pmsx'
    | 'database'
    | 'system_setup'
    | 'supplier'
    | 'account_settings'

export const TEAM_META: Record<TeamSlug, { labelKey: string, introPath: string, icon: string }> = {
  overview: { labelKey: 'team.overview', introPath: '/', icon: 'i-lucide-layout-dashboard' },
  pmsx: { labelKey: 'team.pmsx', introPath: '/pmsx', icon: 'i-lucide-shopping-cart' },
  database: { labelKey: 'team.database', introPath: '/database', icon: 'i-lucide-database' },
  system_setup: { labelKey: 'team.systemSetup', introPath: '/system-setup', icon: 'i-lucide-settings' },
  supplier: { labelKey: 'team.supplier', introPath: '/supplier', icon: 'i-lucide-building-2' },
  account_settings: { labelKey: 'team.accountSettings', introPath: '/account-settings', icon: 'i-lucide-user-cog' }
}

export const INTERNAL_TEAM_SWITCHER_ORDER: readonly TeamSlug[] = [
  'overview',
  'pmsx',
  'database',
  'system_setup'
]

function hasAccessCode(codes: string[], code: string): boolean {
  const normalized = code.toUpperCase()
  return codes.some(item => String(item).toUpperCase() === normalized)
}

export function getInternalTeamSwitcherOrder(): TeamSlug[] {
  return [...INTERNAL_TEAM_SWITCHER_ORDER]
}

export function getTeamIntroPath(slug: TeamSlug): string {
  return TEAM_META[slug].introPath
}

export function getTeamSlugForRoute(path: string): TeamSlug {
  if (path.startsWith('/account-settings')) return 'account_settings'
  if (path.startsWith('/supplier')) return 'supplier'
  if (path.startsWith('/pmsx')) return 'pmsx'
  if (path.startsWith('/database')) return 'database'
  if (path.startsWith('/system-setup')) return 'system_setup'
  return 'overview'
}

export function resolveSidebarTeamSlugForRoute(path: string): TeamSlug {
  const slug = getTeamSlugForRoute(path)
  if (slug === 'account_settings') return 'overview'
  return slug
}

export type DashboardTeamSelection = {
  slug: TeamSlug
  labelKey: string
  icon: string
  to: string
}

export interface BreadcrumbItem {
  label: string
  icon?: string
  to?: string
}

export const teamDefaultRoutes: Record<string, string> = Object.fromEntries(
  (Object.keys(TEAM_META) as TeamSlug[]).map(slug => [
    TEAM_META[slug].labelKey,
    TEAM_META[slug].introPath
  ])
)

function findBreadcrumbItems(items: any[], path: string): BreadcrumbItem[] | null {
  for (const item of items) {
    const to = typeof item.to === 'string' ? item.to : undefined
    if (to && path === to) {
      return [{ label: item.label ?? '', icon: item.icon, to }]
    }
    if (item.children) {
      const found = findBreadcrumbItems(item.children, path)
      if (found) return [{ label: item.label ?? '', icon: item.icon }, ...found]
    }
  }
  for (const item of items) {
    const to = typeof item.to === 'string' ? item.to : undefined
    if (to && path.startsWith(`${to}/`)) {
      return [{ label: item.label ?? '', icon: item.icon, to }]
    }
  }
  return null
}

export function getBreadcrumbItems(
  path: string,
  teamLinksMap: Partial<Record<TeamSlug, NavigationMenuItem[]>>,
  t: (key: string) => string
): BreadcrumbItem[] {
  const slug = getTeamSlugForRoute(path)
  if (slug === 'overview') return [{ label: t('team.overview'), icon: 'i-lucide-house' }]

  const teamLabel = t(TEAM_META[slug].labelKey)
  const crumbs = findBreadcrumbItems(teamLinksMap[slug] ?? [], path)
  const teamItem: BreadcrumbItem = {
    label: teamLabel,
    to: getTeamIntroPath(slug)
  }

  return crumbs ? [teamItem, ...crumbs] : [teamItem]
}

export function getSupplierBreadcrumbItems(
  path: string,
  links: NavigationMenuItem[]
): BreadcrumbItem[] {
  return findBreadcrumbItems(links, path) ?? []
}

export function createSupplierLinks(
  t: (key: string) => string,
  closeMenu?: () => void,
  pendingQuotations = 0
): NavigationMenuItem[] {
  return [
    {
      label: t('team.overview'),
      icon: 'i-lucide-house',
      to: '/supplier',
      onSelect: closeMenu
    },
    {
      label: t('nav.supplierInfo'),
      icon: 'i-lucide-users-round',
      to: '/supplier/profile',
      onSelect: closeMenu
    },
    {
      label: t('supplierPortal.quotePageTitle'),
      icon: 'i-lucide-file-text',
      to: '/supplier/quotation',
      badge: pendingQuotations > 0 ? { label: String(pendingQuotations), color: 'warning' as const, variant: 'solid' as const } : undefined,
      onSelect: closeMenu
    },
    {
      label: t('supplierPortal.ordersHeading'),
      icon: 'i-lucide-shopping-cart',
      to: '/supplier/order',
      onSelect: closeMenu
    },
    {
      label: t('supplierPortal.deliveryNotesHeading'),
      icon: 'i-lucide-truck',
      to: '/supplier/delivery-notes',
      onSelect: closeMenu
    }
  ]
}

/** Tạm ẩn khỏi menu trong lúc làm tài liệu; trang vẫn mở được bằng URL. Đổi thành true để hiện lại. */
const SHOW_PURCHASE_ORDER: boolean = false

export function createTeamLinksMap(
  t: (key: string) => string,
  closeMenu?: () => void,
  modules: string[] = []
): Partial<Record<TeamSlug, NavigationMenuItem[]>> {
  const pmsxLinks: NavigationMenuItem[] = []

  const goodsRequestChildren: NavigationMenuItem[] = []
  if (hasAccessCode(modules, 'REQUEST_INQUIRY')) {
    goodsRequestChildren.push({
      label: t('requestInquiry.pageTitle'),
      to: '/pmsx/goods-requests/request-inquiry',
      onSelect: closeMenu
    })
  }
  if (hasAccessCode(modules, 'REQUEST_PURCHASE')) {
    goodsRequestChildren.push({
      label: t('purchaseRequest.pageTitle'),
      to: '/pmsx/goods-requests/purchase-request',
      onSelect: closeMenu
    })
  }
  if (hasAccessCode(modules, 'REQUEST_PURCHASE_EXCEPTION')) {
    goodsRequestChildren.push({
      label: t('purchaseRequestException.pageTitle'),
      to: '/pmsx/goods-requests/purchase-request-exception',
      onSelect: closeMenu
    })
  }
  if (goodsRequestChildren.length) {
    pmsxLinks.push({
      label: t('nav.pmsxGoodsRequestSection'),
      icon: 'i-lucide-package',
      value: 'goods-requests',
      children: goodsRequestChildren
    })
  }

  const quoteChildren: NavigationMenuItem[] = []
  if (hasAccessCode(modules, 'QUOTATION_REQUEST')) {
    quoteChildren.push({
      label: t('quoteRequest.pageTitle'),
      to: '/pmsx/quote-management/quotation-request',
      onSelect: closeMenu
    })
  }
  if (hasAccessCode(modules, 'QUOTATION')) {
    quoteChildren.push({
      label: t('nav.pmsxQuoteManage'),
      to: '/pmsx/quote-management/quotation',
      onSelect: closeMenu
    })
  }
  if (hasAccessCode(modules, 'QUOTATION_REVIEW')) {
    quoteChildren.push({
      label: t('quotationReview.pageTitle'),
      to: '/pmsx/quote-management/quotation-review',
      onSelect: closeMenu
    })
  }
  if (quoteChildren.length) {
    pmsxLinks.push({
      label: t('nav.pmsxQuoteSection'),
      icon: 'i-lucide-quote',
      value: 'quotation-and-supplier-selection',
      children: quoteChildren
    })
  }

  if (SHOW_PURCHASE_ORDER && hasAccessCode(modules, 'PURCHASE_ORDER')) {
    pmsxLinks.push({
      label: t('nav.pmsxPurchaseOrderSection'),
      icon: 'i-lucide-shopping-bag',
      value: 'purchase-orders',
      children: [{
        label: t('purchaseOrder.pageTitle'),
        to: '/pmsx/purchase-orders/purchase-order',
        onSelect: closeMenu
      }]
    })
  }

  const catalogChildren: NavigationMenuItem[] = []
  if (hasAccessCode(modules, 'SUPPLIER')) {
    catalogChildren.push({
      label: t('team.supplier'),
      to: '/pmsx/catalog/supplier',
      onSelect: closeMenu
    })
  }
  if (hasAccessCode(modules, 'CURRENCY')) {
    catalogChildren.push({
      label: t('nav.pmsxCatCurrency'),
      to: '/pmsx/catalog/currency',
      onSelect: closeMenu
    })
  }
  if (catalogChildren.length) {
    pmsxLinks.push({
      label: t('nav.pmsxCatalogSection'),
      icon: 'i-lucide-list-ordered',
      value: 'danh-muc',
      children: catalogChildren
    })
  }

  const inventoryChildren: NavigationMenuItem[] = []
  if (hasAccessCode(modules, 'INVENTORY_DASHBOARD')) {
    inventoryChildren.push({
      label: t('nav.pmsxInventoryDashboard'),
      to: '/pmsx/inventory/dashboard',
      onSelect: closeMenu
    })
  }
  if (hasAccessCode(modules, 'INVENTORY_SESSION')) {
    inventoryChildren.push({
      label: t('nav.pmsxInventorySessions'),
      to: '/pmsx/inventory/sessions',
      onSelect: closeMenu
    })
  }
  if (hasAccessCode(modules, 'INVENTORY_REPORT')) {
    inventoryChildren.push({
      label: t('nav.pmsxInventoryReports'),
      to: '/pmsx/inventory/reports',
      onSelect: closeMenu
    })
  }
  if (hasAccessCode(modules, 'INVENTORY_CATALOG')) {
    inventoryChildren.push({
      label: t('nav.pmsxInventoryCatalog'),
      to: '/pmsx/inventory/catalog',
      onSelect: closeMenu
    })
  }
  if (inventoryChildren.length) {
    pmsxLinks.push({
      label: t('nav.pmsxInventorySection'),
      icon: 'i-lucide-clipboard-check',
      value: 'quan-ly-kiem-ke',
      children: inventoryChildren
    })
  }

  const databaseLinks: NavigationMenuItem[] = []
  if (hasAccessCode(modules, 'PURCHASE_GOODS_PRICE')) {
    databaseLinks.push({
      label: t('nav.databasePurchaseGoodsPrice'),
      icon: 'i-lucide-trending-up',
      to: '/database/purchase-goods-price',
      onSelect: closeMenu
    })
  }

  const systemSetupLinks: NavigationMenuItem[] = [
    {
      label: t('nav.systemConfiguration'),
      icon: 'i-lucide-book-open',
      to: '/system-setup',
      onSelect: closeMenu
    }
  ]
  // Access control is hidden from the UI on purpose; /system-setup/access-control still works by URL.

  return {
    pmsx: pmsxLinks,
    database: databaseLinks,
    system_setup: systemSetupLinks
  }
}
