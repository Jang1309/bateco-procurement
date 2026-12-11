/**
 * Status colours and labels shared by the inventory pages.
 * Colour is never the only signal: every badge also carries its label.
 * neutral = not started, info = in progress, warning = waiting/attention,
 * success = done/approved, error = problem/expired.
 */
type Translate = (key: string) => string
export type StatusColor = 'neutral' | 'info' | 'warning' | 'success' | 'error'

const SESSION: Record<string, { key: string, color: StatusColor, icon: string }> = {
  draft: { key: 'inventory.statusDraft', color: 'neutral', icon: 'i-lucide-file-pen' },
  in_progress: { key: 'inventory.statusInProgress', color: 'info', icon: 'i-lucide-clipboard-pen' },
  pending_review: { key: 'inventory.statusPendingReview', color: 'warning', icon: 'i-lucide-hourglass' },
  completed: { key: 'inventory.statusCompleted', color: 'success', icon: 'i-lucide-circle-check' },
  cancelled: { key: 'inventory.statusCancelled', color: 'error', icon: 'i-lucide-circle-x' }
}

const LINE: Record<string, { key: string, color: StatusColor }> = {
  pending: { key: 'inventory.linePending', color: 'neutral' },
  counted: { key: 'inventory.lineCounted', color: 'info' },
  pending_review: { key: 'inventory.statusPendingReview', color: 'warning' },
  approved: { key: 'inventory.lineApproved', color: 'success' },
  recount_required: { key: 'inventory.lineRecount', color: 'error' }
}

export const INVENTORY_EXPIRY_CODES = ['expired', 'urgent', 'soon', 'watch', 'valid', 'unknown', 'insufficient'] as const

const EXPIRY: Record<string, { key: string, color: StatusColor }> = {
  expired: { key: 'inventory.expiryExpired', color: 'error' },
  urgent: { key: 'inventory.expiryUrgent', color: 'error' },
  soon: { key: 'inventory.expirySoon', color: 'warning' },
  watch: { key: 'inventory.expiryWatch', color: 'warning' },
  valid: { key: 'inventory.expiryValid', color: 'success' },
  unknown: { key: 'inventory.expiryUnknown', color: 'neutral' },
  insufficient: { key: 'inventory.expiryInsufficient', color: 'neutral' }
}

export function sessionStatusMeta(status: string, t: Translate) {
  const meta = SESSION[status]
  return { label: meta ? t(meta.key) : status, color: meta?.color ?? 'neutral', icon: meta?.icon ?? 'i-lucide-circle' }
}

export function lineStatusMeta(status: string, t: Translate) {
  const meta = LINE[status]
  return { label: meta ? t(meta.key) : status, color: meta?.color ?? 'neutral' }
}

export function expiryMeta(code: string, t: Translate) {
  const meta = EXPIRY[code]
  return { label: meta ? t(meta.key) : code, color: meta?.color ?? 'neutral' }
}

const ACTIVITY = [
  'session_created', 'session_updated', 'session_started', 'session_submitted', 'session_completed', 'session_cancelled',
  'members_updated', 'item_created', 'item_updated', 'item_deleted', 'item_counted', 'item_submitted', 'item_approved',
  'item_recount_requested', 'items_imported', 'book_quantity_updated', 'book_quantity_imported', 'attachment_uploaded',
  'attachment_deleted', 'inventory_exported'
]

export function activityLabel(action: string, t: Translate) {
  return ACTIVITY.includes(action) ? t(`inventory.activity.${action}`) : action
}

/** Tailwind classes for bar fills; kept as literals so Tailwind keeps them. */
export const STATUS_FILL: Record<StatusColor, string> = {
  neutral: 'bg-neutral-400 dark:bg-neutral-500',
  info: 'bg-sky-500',
  warning: 'bg-amber-500',
  success: 'bg-primary',
  error: 'bg-red-500'
}
