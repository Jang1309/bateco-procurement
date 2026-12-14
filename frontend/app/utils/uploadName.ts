export function hasSingleFileExtension(name: string): boolean {
  // Keep in sync with ScanUploads in Laravel.
  return !/[\p{Cc}\p{Cf}\u2024\u3002\uFE52\uFF0E\uFF61:/\\]/u.test(name)
    && /^[^.]+\.[A-Za-z0-9]+$/.test(name)
}

export function hasSafeUploadPath(path: string, name: string): boolean {
  const segments = path.replaceAll('\\', '/').split('/')
  if (segments.pop() !== name || !hasSingleFileExtension(name)) return false

  return segments.every(folder =>
    folder !== ''
    && !/[\p{Cc}\p{Cf}\u2024\u3002\uFE52\uFF0E\uFF61:]/u.test(folder)
    && !/[ .]$/.test(folder)
  )
}
