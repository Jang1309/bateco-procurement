import { removeResponseHeader, setResponseHeaders } from 'h3'

const securityHeaders = {
  // The public HTTPS endpoint proxies to Nitro over HTTP.
  'Strict-Transport-Security': 'max-age=31536000',
  'Content-Security-Policy': [
    'default-src \'self\'',
    'script-src \'self\' \'unsafe-inline\'',
    'script-src-attr \'none\'',
    'style-src \'self\' \'unsafe-inline\'',
    'img-src \'self\' https: data: blob:',
    'object-src \'none\'',
    'base-uri \'self\'',
    'form-action \'self\'',
    'frame-ancestors \'none\''
  ].join('; '),
  'X-Frame-Options': 'DENY',
  'X-Content-Type-Options': 'nosniff',
  'Referrer-Policy': 'strict-origin-when-cross-origin',
  'Permissions-Policy': 'camera=(), microphone=(), geolocation=()'
}

export default defineNitroPlugin((nitroApp) => {
  if (import.meta.dev) return

  nitroApp.hooks.hook('request', (event) => {
    setResponseHeaders(event, securityHeaders)
  })

  nitroApp.hooks.hook('beforeResponse', (event, response) => {
    removeResponseHeader(event, 'X-Powered-By')
    if (response.body instanceof Response && response.body.headers.has('X-Powered-By')) {
      response.body.headers.delete('X-Powered-By')
    }
  })
})
