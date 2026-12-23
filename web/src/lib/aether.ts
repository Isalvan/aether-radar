import { ApiError } from './api.ts'
import type { Config } from './types.ts'

const pendingKey = 'aether-radar.volver'
const silent = 'Aether no responde. Vuelve a intentarlo en unos minutos.'

function cookie(name: string) {
  const found = document.cookie.split(/;\s*/).find(part => part.startsWith(name + '='))
  return found ? decodeURIComponent(found.slice(name.length + 1)) : ''
}

async function call(url: string, init: RequestInit = {}) {
  try {
    return await fetch(url, { ...init, credentials: 'include', signal: AbortSignal.timeout(20000) })
  } catch {
    throw new ApiError(0, silent)
  }
}

async function post(config: Config, path: string, body = {}) {
  const ready = await call(config.aetherApiUrl + '/sanctum/csrf-cookie')
  if (!ready.ok) throw new ApiError(ready.status, silent)
  return call(config.aetherApiUrl + '/api/v1/auth' + path, {
    method: 'POST',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': cookie(config.aetherXsrfCookie) },
    body: JSON.stringify(body),
  })
}

export async function aetherLogin(config: Config, email: string, password: string) {
  const { ok, status } = await post(config, '/login', { email, password })
  if (ok) return
  throw new ApiError(status, status === 422 ? 'El correo o la contraseña no son correctos.'
    : status === 429 ? 'Demasiados intentos. Espera un minuto.' : silent)
}

// La sesión es la misma en todas las apps de Aether: al cerrarla aquí se cierra en todas.
export async function aetherLogout(config: Config) {
  const { ok, status } = await post(config, '/logout')
  if (!ok && status !== 401) throw new ApiError(status, 'No se ha podido cerrar la sesión. Vuelve a intentarlo.')
}

export function googleUrl(config: Config) {
  return config.aetherApiUrl + '/api/v1/auth/google/redirect?intent=login&return=' + encodeURIComponent(config.publicUrl)
}

// Google devuelve siempre a la portada: se guarda la pantalla y el enlace compartido para seguir ahí.
export function remember(hash: string, shared: string) {
  try { sessionStorage.setItem(pendingKey, JSON.stringify({ hash, shared })) } catch { /* Se vuelve a la portada. */ }
}

export function recall(): { hash: string, shared: string } | null {
  try {
    const pending = JSON.parse(sessionStorage.getItem(pendingKey) ?? 'null')
    sessionStorage.removeItem(pendingKey)
    return pending
  } catch {
    return null
  }
}

export function googleError(search: string) {
  const params = new URLSearchParams(search)
  if (params.get('google') !== 'error') return ''
  return params.get('code') === 'not_allowed' ? 'Esa cuenta de Google no tiene acceso a Aether.'
    : 'No se ha podido entrar con Google. Vuelve a intentarlo.'
}
