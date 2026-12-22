import type { Alert, Product, Reading, Session, Wallet } from './types.ts';

const KEY = 'aether-radar.token';

export class ApiError extends Error {
  readonly status: number;
  constructor(message: string, status: number) {
    super(message);
    this.status = status;
  }
}

export const token = {
  get: () => localStorage.getItem(KEY),
  set: (value: string) => localStorage.setItem(KEY, value),
  clear: () => localStorage.removeItem(KEY),
};

async function call<T>(method: string, path: string, body?: unknown): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  const bearer = token.get();
  if (bearer) headers.Authorization = `Bearer ${bearer}`;
  if (body !== undefined) headers['Content-Type'] = method === 'PATCH' ? 'application/merge-patch+json' : 'application/json';

  let response: Response;
  try {
    response = await fetch(`/api${path}`, { method, headers, body: body === undefined ? undefined : JSON.stringify(body) });
  } catch {
    throw new ApiError('No hay conexión con el radar.', 0);
  }
  if (!response.ok) {
    const problem = (await response.json().catch(() => null)) as { detail?: string; violations?: { message: string }[] } | null;
    const message = problem?.violations?.map((v) => v.message).join(' ') || problem?.detail;
    throw new ApiError(response.status >= 500 || !message ? 'Algo ha fallado en el servidor. Prueba otra vez.' : message, response.status);
  }
  return (response.status === 204 ? undefined : await response.json()) as T;
}

export interface TrackInput {
  url?: string;
  name?: string;
  priceMinor?: number;
  targetPriceMinor?: number | null;
  walletId?: string | null;
  reserveMinor?: number;
}

export const api = {
  me: () => call<Session>('GET', '/me'),
  demo: () => call<Session>('POST', '/demo'),
  products: () => call<Product[]>('GET', '/products'),
  prices: (id: string) => call<Reading[]>('GET', `/products/${id}/prices`),
  track: (input: TrackInput) => call<Product>('POST', '/products', input),
  update: (id: string, input: Partial<Pick<Product, 'name' | 'targetPriceMinor' | 'walletId' | 'reserveMinor'>>) => call<Product>('PATCH', `/products/${id}`, input),
  remove: (id: string) => call<void>('DELETE', `/products/${id}`),
  check: (id: string) => call<Product>('POST', `/products/${id}/check`),
  addPrice: (id: string, priceMinor: number) => call<Product>('POST', `/products/${id}/prices`, { priceMinor }),
  buy: (id: string, priceMinor: number) => call<Product>('POST', `/products/${id}/buy`, { priceMinor }),
  discard: (id: string) => call<Product>('POST', `/products/${id}/discard`),
  resume: (id: string) => call<Product>('POST', `/products/${id}/resume`),
  wallets: () => call<Wallet[]>('GET', '/wallets'),
  alerts: () => call<Alert[]>('GET', '/alerts'),
  readAlerts: () => call<void>('POST', '/alerts/read'),
  connectFlowt: (value: string) => call<void>('PUT', '/flowt-connection', { token: value }),
  disconnectFlowt: () => call<void>('DELETE', '/flowt-connection'),
};
