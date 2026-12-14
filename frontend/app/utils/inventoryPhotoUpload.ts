import { prepareInventoryPhoto } from './inventoryPhoto'
import { getApiErrorDisplay } from './response'
import { hasSafeUploadPath } from './uploadName'

const PHOTO_SOURCE_EXTENSIONS = new Set(['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif', 'avif', 'gif'])

type Translate = (key: string, options?: Record<string, unknown>) => string

export interface InventoryPhotoUploadOptions {
  /** URL đầy đủ: `${apiBase}/inventory/{chemicals|equipment}/{id}/attachments`. */
  url: string
  token: string | null | undefined
  t: Translate
  onStatus?: (text: string) => void
  onProgress?: (percent: number) => void
}

export interface InventoryPhotoUploadResult {
  uploaded: number
  errors: string[]
}

/**
 * Tải lần lượt từng ảnh (nén/chuyển định dạng trước bằng prepareInventoryPhoto).
 * Kiểm tra tên của cả lượt trước khi tải. Lỗi khi xử lý hoặc gửi từng ảnh được báo theo tên file.
 */
export async function uploadInventoryPhotos(files: File[], options: InventoryPhotoUploadOptions): Promise<InventoryPhotoUploadResult> {
  const { t } = options
  const invalid = files.find(file =>
    !hasSafeUploadPath(file.webkitRelativePath || file.name, file.name) || !PHOTO_SOURCE_EXTENSIONS.has(file.name.split('.').at(-1)?.toLowerCase() ?? '')
  )
  if (invalid) {
    return { uploaded: 0, errors: [`${invalid.name}: ${t('uploads.invalidName')}`] }
  }

  const errors: string[] = []
  let uploaded = 0
  for (const [index, original] of files.entries()) {
    options.onStatus?.(t('inventory.photoUploadingCount', { current: index + 1, total: files.length }))
    options.onProgress?.(0)
    const prepared = await prepareInventoryPhoto(original)
    if (!prepared) {
      errors.push(`${original.name}: ${t('inventory.photoUnsupported')}`)
      continue
    }
    const body = new FormData()
    body.append('file', prepared, prepared.name)
    body.append('original_filename', original.webkitRelativePath || original.name)
    try {
      await postPhoto(body, options)
      uploaded++
    } catch (error) {
      errors.push(`${original.name}: ${getApiErrorDisplay(error) || t('inventory.photoUploadFailed')}`)
    }
  }
  return { uploaded, errors }
}

/** XHR thay vì fetch để có tiến độ tải lên. */
function postPhoto(body: FormData, options: InventoryPhotoUploadOptions) {
  return new Promise<void>((resolve, reject) => {
    const xhr = new XMLHttpRequest()
    xhr.open('POST', options.url)
    xhr.withCredentials = true
    xhr.setRequestHeader('Accept', 'application/json')
    if (options.token) xhr.setRequestHeader('Authorization', `Bearer ${options.token}`)
    xhr.upload.onprogress = (event) => {
      if (event.lengthComputable) options.onProgress?.(Math.round((event.loaded / event.total) * 100))
    }
    xhr.onload = () => {
      if (xhr.status >= 200 && xhr.status < 300) {
        resolve()
        return
      }
      // Lỗi từ web server (vd. 413 quá dung lượng) có thể là HTML: không để JSON.parse làm treo tiến trình.
      try {
        reject(JSON.parse(xhr.responseText))
      } catch {
        reject({ message: options.t('inventory.photoUploadFailedStatus', { status: xhr.status }) })
      }
    }
    xhr.onerror = () => reject({ message: options.t('inventory.photoUploadFailed') })
    xhr.send(body)
  })
}

/** Lấy ảnh từ input file rồi xóa giá trị để chọn lại cùng một ảnh vẫn kích hoạt sự kiện. */
export function takeInputFiles(event: Event): File[] {
  const input = event.target as HTMLInputElement
  const files = Array.from(input.files ?? [])
  input.value = ''
  return files
}
