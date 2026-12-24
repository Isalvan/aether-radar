import { amount } from './money.ts'
import type { NewProduct, Product, ProductPatch, Signal } from './types.ts'

export const labels: Record<Signal, string> = {
  buy: 'Compra ahora',
  wait_price: 'Precio alto',
  wait_money: 'Falta dinero',
  wait_both: 'Ni precio ni dinero',
  learning: 'Sin historial suficiente',
  money_unknown: 'Saldo sin confirmar',
  sold_out: 'Agotado',
}

export function closed(product: Pick<Product, 'status'>) {
  return product.status === 'bought' || product.status === 'discarded'
}

export function groupProducts(products: Product[]) {
  const open = products.filter(p => !closed(p))
  const ready = open.filter(p => p.assessment.signal === 'buy')
  const waiting = open.filter(p => p.assessment.signal !== 'buy')
    .sort((a, b) => a.assessment.distance - b.assessment.distance)
  const archive = products.filter(closed)
    .sort((a, b) => Date.parse(b.closedAt!) - Date.parse(a.closedAt!))
  const saved = archive.reduce((total, p) => total + (p.status === 'discarded' ? p.currentPriceMinor ?? 0 : 0), 0)
  return { ready, waiting, archive, saved }
}

export function hasResult(before: Product, after: Product) {
  return before.lastCheckedAt !== after.lastCheckedAt || before.lastError !== after.lastError ||
    before.currentPriceMinor !== after.currentPriceMinor || before.imageUrl !== after.imageUrl
}

export function safeUrl(input: string | null, httpsOnly = false) {
  if (!input || !/^https?:\/\//i.test(input.trim())) return null
  try {
    const url = new URL(input)
    if (url.username || url.password || (httpsOnly && url.protocol !== 'https:')) return null
    return url.href
  } catch {
    return null
  }
}

export interface ProductFields {
  name: string
  target: string
  wallet: string
  reserve: string
  idealo?: string
}

function productName(value: string) {
  if (!value.trim()) throw new Error('Dale un nombre al producto.')
  return value.trim()
}

function values(fields: ProductFields) {
  return {
    targetPriceMinor: fields.target.trim() ? amount(fields.target, 'El precio objetivo') : null,
    walletId: fields.wallet || null,
    reserveMinor: fields.wallet && fields.reserve.trim() ? amount(fields.reserve, 'La reserva', true) : 0,
  }
}

export function newProduct(fields: ProductFields, source: { link: string } | { price: string }): NewProduct {
  let product: NewProduct
  if ('link' in source) {
    const url = safeUrl(source.link)
    if (!url) throw new Error('Pega un enlace de tienda que empiece por https:// o http://.')
    product = { url }
  } else if (fields.idealo?.trim() && !source.price.trim()) {
    // Con idealo no hace falta saber el precio: lo trae la primera lectura.
    product = { name: productName(fields.name), idealoRef: fields.idealo.trim() }
  } else {
    product = { name: productName(fields.name), priceMinor: amount(source.price, 'El precio actual') }
  }
  if (fields.idealo?.trim()) product.idealoRef = fields.idealo.trim()
  const { targetPriceMinor, walletId, reserveMinor } = values(fields)
  if (targetPriceMinor !== null) product.targetPriceMinor = targetPriceMinor
  if (walletId) product.walletId = walletId
  if (reserveMinor) product.reserveMinor = reserveMinor
  return product
}

export function changes(product: Product, fields: ProductFields): ProductPatch {
  const name = productName(fields.name)
  const { targetPriceMinor, walletId, reserveMinor } = values(fields)
  const patch: ProductPatch = {}
  if (name !== product.name) patch.name = name
  if (targetPriceMinor !== product.targetPriceMinor) patch.targetPriceMinor = targetPriceMinor
  if (walletId !== product.walletId) patch.walletId = walletId
  if (reserveMinor !== product.reserveMinor) patch.reserveMinor = reserveMinor
  if (fields.idealo !== undefined && (fields.idealo.trim() || null) !== (product.idealoRef ?? null)) patch.idealoRef = fields.idealo.trim() || null
  return patch
}

export function priceOrigin(product: Pick<Product, 'priceSource' | 'priceShop'>) {
  return product.priceSource === 'idealo' ? `${product.priceShop} · según idealo` : null
}

const calendar = new Intl.DateTimeFormat('es-ES', {day: 'numeric', month: 'short', year: 'numeric'})
const timestamp = new Intl.DateTimeFormat('es-ES', {
  day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit',
})
const short = new Intl.DateTimeFormat('es-ES', {day: 'numeric', month: 'short'})

export function date(iso: string, style: 'day' | 'time' | 'short' = 'day') {
  return (style === 'day' ? calendar : style === 'time' ? timestamp : short).format(new Date(iso))
}

const relative = new Intl.RelativeTimeFormat('es-ES', { numeric: 'auto' })

// Durante la última semana se entiende mejor «hace 3 horas» que una fecha.
export function ago(iso: string, now = Date.now()) {
  const minutes = Math.floor((now - Date.parse(iso)) / 60000)
  if (minutes < 1) return 'ahora mismo'
  if (minutes < 60) return relative.format(-minutes, 'minute')
  if (minutes < 1440) return relative.format(-Math.floor(minutes / 60), 'hour')
  const midnight = (time: number) => new Date(time).setHours(0, 0, 0, 0)
  const days = Math.round((midnight(now) - midnight(Date.parse(iso))) / 86400000)
  return days < 7 ? relative.format(-days, 'day') : date(iso)
}

export function matches(product: Product, search: string) {
  const plain = (text: string) => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase()
  const name = plain(product.name + ' ' + (product.store ?? ''))
  return plain(search).split(/\s+/).every(word => name.includes(word))
}

export const sourceLabel = { demo: 'Demo', manual: 'A mano', shop: 'Tienda', idealo: 'Según idealo' }
