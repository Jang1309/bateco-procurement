export function getApiPayload(input: any) {
  if (input == null) {
    return null
  }

  const parseIfJsonString = (raw: unknown): unknown => {
    if (typeof raw !== 'string')
      return raw
    try {
      return JSON.parse(raw) as unknown
    } catch {
      return raw
    }
  }

  const isDirectApiEnvelope = (value: unknown): value is Record<string, unknown> => {
    if (!value || typeof value !== 'object' || 'response' in (value as Record<string, unknown>)) {
      return false
    }

    const o = value as Record<string, unknown>
    return 'success' in o || 'error' in o || ('message' in o && 'data' in o)
  }

  let raw: unknown
  if (isDirectApiEnvelope(input)) {
    raw = input
  } else {
    raw = input.data
      ?? input.response?._data
      ?? input._data
      ?? input
  }

  raw = parseIfJsonString(raw)

  if (raw && typeof raw === 'object') {
    const o = raw as Record<string, unknown>
    const inner = o.data
    if (
      inner
      && typeof inner === 'object'
      && ('error' in inner || 'success' in inner)
    ) {
      return inner as Record<string, unknown>
    }
  }

  return raw as Record<string, unknown> | null
}

const GENERIC_API_MESSAGES = new Set([
  'dữ liệu gửi lên không hợp lệ.',
  'dữ liệu gửi lên không hợp lệ',
  'the submitted data is invalid.',
  'the submitted data is invalid',
  'yêu cầu không hợp lệ.',
  'yêu cầu không hợp lệ',
  'the request is invalid.',
  'the request is invalid'
])

function isGenericApiMessage(message: string): boolean {
  return GENERIC_API_MESSAGES.has(message.trim().toLowerCase())
}

export function getApiMessage(input: any): string {
  const fieldText = combineFieldErrorMessages(getApiFieldErrors(input))
  const payload = getApiPayload(input)

  if (!payload && !fieldText) return ''

  const apiErr = payload?.error as Record<string, unknown> | undefined
  let topMessage = ''

  if (typeof apiErr?.message === 'string' && apiErr.message.trim()) {
    topMessage = apiErr.message.trim()
  } else if (typeof payload?.message === 'string' && payload.message.trim()) {
    topMessage = payload.message.trim()
  }

  if (fieldText && (!topMessage || isGenericApiMessage(topMessage) || apiErr?.code === 'VALIDATION_ERROR')) {
    return fieldText
  }

  return topMessage || fieldText
}

export function getApiErrorDisplay(input: any): string {
  return getApiMessage(input)
}

function combineFieldErrorMessages(errors: Array<{ name: string, message: string }>): string {
  return errors
    .map(item => item.message.trim())
    .filter(Boolean)
    .slice(0, 3)
    .join(' ')
}

export function getApiFieldErrors(input: any): Array<{ name: string, message: string }> {
  const payload = getApiPayload(input)
  if (!payload || typeof payload !== 'object')
    return []

  const err = payload.error as Record<string, unknown> | undefined
  const details = err?.details as Record<string, unknown> | undefined
  let fields: unknown = details?.fields

  if (!fields || typeof fields !== 'object' || Array.isArray(fields)) {
    const laravel = payload.errors as unknown
    if (laravel && typeof laravel === 'object' && !Array.isArray(laravel))
      fields = laravel
  }

  if (!fields || typeof fields !== 'object' || Array.isArray(fields)) {
    return []
  }

  const result: Array<{ name: string, message: string }> = []

  for (const [name, value] of Object.entries(fields as Record<string, unknown>)) {
    if (Array.isArray(value) && value.length > 0) {
      result.push({
        name,
        message: String(value[0])
      })
      continue
    }

    if (typeof value === 'string' && value.trim()) {
      result.push({
        name,
        message: value
      })
    }
  }

  return result
}

export function getApiStatus(input: any): number | undefined {
  const status = input?.response?.status ?? input?.statusCode ?? input?.status
  return typeof status === 'number' ? status : undefined
}

export function isSafeRedirectPath(value: unknown): value is string {
  return typeof value === 'string'
    && value.startsWith('/')
    && !value.startsWith('//')
    && !value.startsWith('/\\')
}
