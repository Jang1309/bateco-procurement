export type ImagePayload = {
  image?: string | null
  image_url?: string | null
}

const SUPPLIER_IMAGE_DIR = 'files/images/users'

export function resolveApiOrigin(): string | null {
  try {
    const config = useRuntimeConfig()
    const apiBase = String(config.public.apiBase ?? '').replace(/\/+$/, '')
    if (!apiBase) return null
    return apiBase.replace(/\/api$/i, '')
  } catch {
    return null
  }
}

export function buildSupplierImageUrl(filename: string): string | null {
  const name = filename.trim()
  if (!name || name.includes('/') || name.includes('\\')) return null

  const origin = resolveApiOrigin()
  if (!origin) return null

  return `${origin}/storage/${SUPPLIER_IMAGE_DIR}/${encodeURIComponent(name)}`
}

function isLocalhostUrl(url: string): boolean {
  try {
    const host = new URL(url).hostname
    return host === 'localhost' || host === '127.0.0.1'
  } catch {
    return false
  }
}

function shouldIgnoreImageUrl(url: string): boolean {
  if (typeof window === 'undefined') return false
  if (!isLocalhostUrl(url)) return false
  const host = window.location.hostname
  return host !== 'localhost' && host !== '127.0.0.1'
}

export function resolveImageDisplaySrc(
  profile: ImagePayload | null | undefined
): string | null {
  if (!profile) return null

  const url = profile.image_url?.trim()
  if (url && !shouldIgnoreImageUrl(url)) return url

  const image = profile.image?.trim()
  if (!image) return null
  if (image.startsWith('data:')) return image

  const built = buildSupplierImageUrl(image)
  if (built) return built

  return url ?? null
}

export async function readFileAsDataUri(file: File): Promise<string> {
  return await new Promise((resolve, reject) => {
    const reader = new FileReader()
    reader.onload = () => resolve(String(reader.result ?? ''))
    reader.onerror = () => reject(reader.error ?? new Error('Failed to read file'))
    reader.readAsDataURL(file)
  })
}
