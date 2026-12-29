/**
 * FE module gates for feature pages (deep-link harden).
 * Intro pages /pmsx, /database, /system-setup are hardcoded FE shells (not auth).
 * API remains the source of truth via internal.fn.
 *
 * modules.route in DB is area-agnostic (e.g. /catalog/supplier) so renaming
 * FE shells does not require reseeding module routes.
 */

export type ModuleUiArea = 'PMSX' | 'DATABASE' | 'SYSTEM_SETUP' | 'OTHER'

/** Longer prefixes first so quotation-request wins over quotation. */
const MODULE_ROUTE_GUARDS: readonly { prefix: string, module: string, area: ModuleUiArea }[] = [
  { prefix: '/pmsx/goods-requests/request-inquiry', module: 'REQUEST_INQUIRY', area: 'PMSX' },
  { prefix: '/pmsx/goods-requests/purchase-request-exception', module: 'REQUEST_PURCHASE_EXCEPTION', area: 'PMSX' },
  { prefix: '/pmsx/goods-requests/purchase-request', module: 'REQUEST_PURCHASE', area: 'PMSX' },
  { prefix: '/pmsx/purchase-orders/purchase-order', module: 'PURCHASE_ORDER', area: 'PMSX' },
  { prefix: '/pmsx/quote-management/quotation-request', module: 'QUOTATION_REQUEST', area: 'PMSX' },
  { prefix: '/pmsx/quote-management/quotation-review', module: 'QUOTATION_REVIEW', area: 'PMSX' },
  { prefix: '/pmsx/quote-management/quotation', module: 'QUOTATION', area: 'PMSX' },
  { prefix: '/pmsx/inventory/dashboard', module: 'INVENTORY_DASHBOARD', area: 'PMSX' },
  { prefix: '/pmsx/inventory/sessions', module: 'INVENTORY_SESSION', area: 'PMSX' },
  { prefix: '/pmsx/inventory/reports', module: 'INVENTORY_REPORT', area: 'PMSX' },
  { prefix: '/pmsx/inventory/catalog', module: 'INVENTORY_CATALOG', area: 'PMSX' },
  { prefix: '/pmsx/catalog/supplier', module: 'SUPPLIER', area: 'PMSX' },
  { prefix: '/pmsx/catalog/currency', module: 'CURRENCY', area: 'PMSX' },
  { prefix: '/database/purchase-goods-price', module: 'PURCHASE_GOODS_PRICE', area: 'DATABASE' },
  { prefix: '/system-setup/access-control', module: 'ACCESS_CONTROL', area: 'SYSTEM_SETUP' }
]

const UI_AREA_ORDER: readonly ModuleUiArea[] = ['PMSX', 'DATABASE', 'SYSTEM_SETUP', 'OTHER']

function pathMatchesPrefix(path: string, prefix: string): boolean {
  return path === prefix || path.startsWith(`${prefix}/`)
}

export function requiredModuleForPath(path: string): string | null {
  for (const rule of MODULE_ROUTE_GUARDS) {
    if (pathMatchesPrefix(path, rule.prefix)) return rule.module
  }
  return null
}

/** UI-only: group access-control modules by module code → FE area map. Not an auth layer. */
export function moduleUiAreaFromCode(code: string | null | undefined): ModuleUiArea {
  const normalized = String(code ?? '').trim().toUpperCase()
  if (!normalized) return 'OTHER'
  const rule = MODULE_ROUTE_GUARDS.find(item => item.module === normalized)
  return rule?.area ?? 'OTHER'
}

export function moduleUiAreaOrder(): readonly ModuleUiArea[] {
  return UI_AREA_ORDER
}
