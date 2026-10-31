/**
 * Serves the same background image used by the system picker
 * (`.auth-portal__page-bg` → background-auth2.png) for the SSO HTML overlay.
 */
import { createReadStream, existsSync } from 'node:fs'
import { join } from 'node:path'
import { createError, sendStream, setHeader } from 'h3'

export default defineEventHandler((event) => {
  const filePath = join(process.cwd(), 'app/assets/img/auth/background-auth2.png')
  if (!existsSync(filePath)) {
    throw createError({ statusCode: 404, statusMessage: 'Background not found' })
  }

  setHeader(event, 'content-type', 'image/png')
  setHeader(event, 'cache-control', 'public, max-age=86400, immutable')
  return sendStream(event, createReadStream(filePath))
})
