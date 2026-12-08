import type { LineField } from './inventoryLines'
import { getApiFieldErrors } from './response'

type Translate = (key: string, options?: Record<string, unknown>) => string

/** Cùng quy tắc với InventoryValueParser::decimal: không âm, tối đa 12 chữ số phần nguyên, 6 chữ số thập phân. */
const DECIMAL = /^(?:0|[1-9]\d{0,11})(?:\.\d{1,6})?$/
const DATE = /^\d{4}-\d{2}-\d{2}$/

export type FieldErrors = Record<string, string>

function validDate(raw: string) {
  if (!DATE.test(raw)) return false
  const date = new Date(`${raw}T00:00:00Z`)
  return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === raw
}

export function requiredMessage(t: Translate, label: string) {
  return t('inventory.validationRequired', { field: label })
}

/**
 * Kiểm tra form dòng hàng trước khi gửi, để báo cùng lúc mọi trường sai kèm tên trường.
 * Backend vẫn kiểm tra lại; lỗi backend được gộp vào bằng serverFieldErrors.
 * `count: true`: form kiểm đếm, các trường countRequired là bắt buộc (cần đủ để gửi xác nhận dòng).
 */
export function validateLineForm(
  fields: LineField[],
  form: Record<string, string>,
  t: Translate,
  options: { count?: boolean } = {}
): FieldErrors {
  const errors: FieldErrors = {}
  for (const field of fields) {
    const label = t(field.labelKey)
    const raw = (form[field.key] ?? '').trim()
    const required = field.required || (options.count && field.countRequired)
    if (raw === '') {
      if (required) errors[field.key] = requiredMessage(t, label)
      continue
    }
    if (field.max && raw.length > field.max) {
      errors[field.key] = t('inventory.validationTooLong', { field: label, max: field.max })
    } else if (field.type === 'decimal' && !DECIMAL.test(raw)) {
      errors[field.key] = t('inventory.validationDecimal', { field: label })
    } else if (field.type === 'date' && !validDate(raw)) {
      errors[field.key] = t('inventory.validationDate', { field: label })
    } else if (field.type === 'year' && (!/^\d{4}$/.test(raw) || Number(raw) < 1900 || Number(raw) > 2100)) {
      errors[field.key] = t('inventory.validationYear', { field: label })
    }
  }
  const made = (form.manufacturing_date ?? '').trim()
  const expiry = (form.expiry_date ?? '').trim()
  const hasDates = fields.some(field => field.key === 'expiry_date')
  if (hasDates && !errors.expiry_date && !errors.manufacturing_date && made && expiry && expiry < made) {
    errors.expiry_date = t('inventory.validationExpiryOrder')
  }
  return errors
}

/** Lỗi theo trường từ backend (422), hiển thị ngay dưới trường tương ứng. */
export function serverFieldErrors(error: unknown): FieldErrors {
  const errors: FieldErrors = {}
  for (const item of getApiFieldErrors(error)) errors[item.name] = item.message
  return errors
}

/**
 * Lỗi của trường không có trên form đang mở (vd. gửi xác nhận cần "Khối lượng tịnh/đơn vị" nhưng form kiểm đếm
 * không có trường này): ghép tên trường vào để người dùng biết chỗ cần bổ sung.
 */
export function otherFieldErrors(errors: FieldErrors, shownKeys: string[], labels: Record<string, string>): string[] {
  return Object.entries(errors)
    .filter(([key]) => !shownKeys.includes(key))
    .map(([key, message]) => `${labels[key] ?? key}: ${message}`)
}

export function fieldLabels(fields: LineField[], t: Translate): Record<string, string> {
  return Object.fromEntries(fields.map(field => [field.key, t(field.labelKey)]))
}

export function hasErrors(errors: FieldErrors) {
  return Object.keys(errors).length > 0
}
