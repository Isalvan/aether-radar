import type { Alert, Config, NewProduct, Product, ProductPatch, Reading, Session, Wallet } from './types.ts'
import { euroText } from './money.ts'

export class ApiError extends Error {
  status: number
  constructor(status: number, message: string) {
    super(message)
    this.status = status
  }
}

export function message(error: unknown) {
  return error instanceof Error ? euroText(error.message) : 'Algo ha fallado. Vuelve a intentarlo.'
}

export const offline = 'Sin conexión. Comprueba tu red y vuelve a intentarlo.'

function errorText(status: number, data?: { violations?: {message: string}[], detail?: string }) {
  if (status === 401) return 'La sesión no vale o ha caducado.'
  if (status >= 500) return 'El radar no responde. Vuelve a intentarlo en unos minutos.'
  const specific = data?.violations?.map(v => v.message).join(' ') || data?.detail
  if (specific) return specific
  switch (status) {
    case 403: return 'No puedes hacer eso.'
    case 404: return 'No se ha encontrado el producto.'
    case 409: return 'El producto ya no admite esta acción. Vuelve a cargarlo.'
    case 424: return 'Flowt no responde. Puedes seguir vigilando precios.'
    case 429: return 'Demasiadas peticiones. Espera unos minutos antes de volver a intentarlo.'
    default: return 'No se ha podido completar la petición. Vuelve a intentarlo.'
  }
}

export type Client = ReturnType<typeof api>

export function api(token = '', signal?: AbortSignal, rejected?: (status: 401 | 403) => void) {
  async function request<T>(path: string, method = 'GET', body?: unknown): Promise<T> {
    const headers: Record<string, string> = { Accept: 'application/json' }
    if (token) headers.Authorization = 'Bearer ' + token
    if (body !== undefined) {
      headers['Content-Type'] = method === 'PATCH' ? 'application/merge-patch+json' : 'application/json'
    }
    const timeout = AbortSignal.timeout(20000)
    let response: Response
    try {
      response = await fetch('/api' + path, {
        method, headers, body: JSON.stringify(body), redirect: 'error', cache: 'no-store',
        signal: signal ? AbortSignal.any([signal, timeout]) : timeout,
      })
    } catch {
      throw new ApiError(0, timeout.aborted ? 'El radar tarda en responder. Vuelve a intentarlo.' : offline)
    }
    if ((response.status === 401 || response.status === 403) && !signal?.aborted) rejected?.(response.status)
    if (!response.ok) {
      const problem = response.status === 401 || response.status >= 500
        ? undefined : await response.json().catch(() => undefined)
      throw new ApiError(response.status, errorText(response.status, problem))
    }
    if (response.status === 204) return undefined as T
    try {
      return await response.json() as T
    } catch {
      throw new ApiError(0, 'No se ha podido leer la respuesta del radar.')
    }
  }

  return {
    config: () => request<Config>('/config'),
    me: () => request<Session>('/me'),
    list: () => request<Product[]>('/products'),
    product: (id: string) => request<Product>('/products/' + encodeURIComponent(id)),
    add: (data: NewProduct) => request<Product>('/products', 'POST', data),
    edit: (id: string, patch: ProductPatch) => request<Product>('/products/' + encodeURIComponent(id), 'PATCH', patch),
    remove: (id: string) => request<void>('/products/' + encodeURIComponent(id), 'DELETE'),
    history: (id: string) => request<Reading[]>('/products/' + encodeURIComponent(id) + '/prices'),
    action: (id: string, action: 'prices' | 'buy' | 'check' | 'discard' | 'resume', priceMinor?: number) =>
      request<Product>('/products/' + encodeURIComponent(id) + '/' + action, 'POST',
        priceMinor === undefined ? undefined : { priceMinor }),
    wallets: () => request<Wallet[]>('/wallets'),
    alerts: () => request<Alert[]>('/alerts'),
    markRead: () => request<void>('/alerts/read', 'POST'),
    connect: (key: string) => request<void>('/flowt-connection', 'PUT', { token: key }),
    disconnect: () => request<void>('/flowt-connection', 'DELETE'),
  }
}
