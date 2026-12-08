/** Định dạng backend nhận (config/inventory.php: attachments.mimes). */
export const INVENTORY_PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp']

/** Cạnh dài tối đa sau khi thu nhỏ: đủ rõ nhãn mác, lô, serial mà file chỉ còn khoảng 1 MB. */
const MAX_EDGE = 2560
/** Ảnh đúng định dạng và nhỏ hơn ngưỡng này được gửi nguyên bản. */
const COMPRESS_ABOVE_BYTES = 3 * 1024 * 1024
const JPEG_QUALITY = 0.85

function loadImage(file: Blob): Promise<HTMLImageElement> {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file)
    const image = new Image()
    image.onload = () => {
      URL.revokeObjectURL(url)
      resolve(image)
    }
    image.onerror = () => {
      URL.revokeObjectURL(url)
      reject(new Error('decode'))
    }
    image.src = url
  })
}

function canvasBlob(canvas: HTMLCanvasElement): Promise<Blob | null> {
  return new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', JPEG_QUALITY))
}

function jpegName(name: string) {
  const base = name.replace(/\.[^.]*$/, '').trim() || 'anh'
  return `${base}.jpg`
}

/**
 * Chuẩn bị ảnh trước khi tải lên.
 * - Ảnh JPEG/PNG/WebP nhỏ: gửi nguyên bản.
 * - Ảnh lớn (ảnh chụp điện thoại nhiều MB): thu nhỏ về cạnh dài 2560px, JPEG 85%. Trình duyệt áp hướng xoay EXIF khi vẽ.
 * - Định dạng khác mà trình duyệt đọc được (vd. HEIC trên Safari): chuyển sang JPEG.
 * Trả null khi trình duyệt không đọc được ảnh và backend cũng sẽ không nhận.
 */
export async function prepareInventoryPhoto(file: File): Promise<File | null> {
  const supported = INVENTORY_PHOTO_TYPES.includes(file.type)
  if (supported && file.size <= COMPRESS_ABOVE_BYTES) return file

  let image: HTMLImageElement
  try {
    image = await loadImage(file)
  } catch {
    return supported ? file : null
  }
  const width = image.naturalWidth
  const height = image.naturalHeight
  if (width < 1 || height < 1) return supported ? file : null
  const scale = Math.min(1, MAX_EDGE / Math.max(width, height))
  const canvas = document.createElement('canvas')
  canvas.width = Math.max(1, Math.round(width * scale))
  canvas.height = Math.max(1, Math.round(height * scale))
  const context = canvas.getContext('2d')
  if (!context) return supported ? file : null
  // Nền trắng để vùng trong suốt của PNG không thành màu đen khi đổi sang JPEG.
  context.fillStyle = '#ffffff'
  context.fillRect(0, 0, canvas.width, canvas.height)
  context.drawImage(image, 0, 0, canvas.width, canvas.height)
  const blob = await canvasBlob(canvas)
  if (!blob) return supported ? file : null
  if (supported && blob.size >= file.size) return file

  return new File([blob], jpegName(file.name), { type: 'image/jpeg', lastModified: Date.now() })
}
