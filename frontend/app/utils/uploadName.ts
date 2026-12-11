export function hasSingleFileExtension(name: string): boolean {
  // Keep in sync with ScanUploads in Laravel.
  return !/[\p{Cc}\p{Cf}\u2024\u3002\uFE52\uFF0E\uFF61:/\\]/u.test(name)
    && /^[^.]+\.[A-Za-z0-9]+$/.test(name)
}
