import { ApiError, type Client } from './api.ts'
import { closed } from './products.ts'
import type { Alert, Assessment, NewProduct, Product, ProductPatch, Reading, Wallet } from './types.ts'

// La demo entera vive en esta pestaña. Las cuentas son las de api/src/Pricing/PriceAnalyzer.php y
// api/src/Tracking/ProductAssessor.php: si cambian allí, cambian aquí.

type Item = Omit<Product, 'assessment'> & { soldOut: boolean, readings: Reading[] }
interface State { next: number, items: Item[], alerts: Alert[] }

const storageKey = 'aether-radar.demo'
const day = 86400000

const wallets: Wallet[] = [
  { id: 'demo-caprichos', name: 'Caprichos', balanceMinor: 32000 },
  { id: 'demo-tecnologia', name: 'Tecnología', balanceMinor: 54000 },
  { id: 'demo-casa', name: 'Casa', balanceMinor: 15000 },
]

// Un producto por cada respuesta posible: [días atrás, precio, «antes» anunciado].
const examples: { name: string, wallet: string, reserve?: number, target?: number, soldOut?: true, closed?: [Product['status'], number], history: [number, number, number?][] }[] = [
  { name: 'Auriculares con cancelación de ruido', wallet: 'demo-caprichos', history: [[88, 34900], [61, 32900], [40, 34900], [19, 31900], [2, 27900, 31900]] },
  { name: 'Monitor 27" 1440p', wallet: 'demo-tecnologia', reserve: 10000, target: 25000, soldOut: true, history: [[80, 32900], [52, 29900], [30, 31900], [9, 24900]] },
  { name: 'Cafetera espresso', wallet: 'demo-casa', history: [[86, 28900], [57, 27900], [33, 28900], [4, 23900, 28900]] },
  // Subió dos semanas antes de «rebajarse»: el precio de ahora es el de siempre.
  { name: 'Robot aspirador', wallet: 'demo-tecnologia', history: [[89, 29900], [18, 39900], [3, 29900, 44900]] },
  { name: 'Bici de gravel', wallet: 'demo-caprichos', target: 95000, history: [[75, 129900], [44, 119900], [12, 124900]] },
  { name: 'Teclado mecánico', wallet: 'demo-tecnologia', history: [[5, 11900], [1, 10900]] },
  { name: 'Zapatillas de trail', wallet: 'demo-caprichos', target: 9000, closed: ['bought', 37], history: [[70, 12900], [38, 8900]] },
  { name: 'Dron con cámara', wallet: 'demo-tecnologia', closed: ['discarded', 20], history: [[66, 45900], [41, 47900]] },
]

const ago = (days: number) => new Date(Date.now() - days * day).toISOString()

function euros(minor: number) {
  const [whole, cents] = (minor / 100).toFixed(2).split('.')
  return whole!.replace(/\B(?=(\d{3})+$)/g, '.') + (cents === '00' ? '' : ',' + cents) + ' €'
}

interface Point { price: number, at: number, claimed: number | null }

function analyze(points: Point[], target: number | null) {
  const now = Date.now()
  const current = points.at(-1)
  if (!current) return { historyDays: 0, goal: target, lowest: null, median: null, claimed: null, reference: null, doubtful: false }
  const historyDays = Math.floor((now - points[0]!.at) / day)
  const low = lowest(points, now - 90 * day)
  const mid = median(daily(points, now))
  const goal = target ?? (historyDays >= 14 ? Math.min(Math.round(low * 1.02), Math.round(mid * .95)) : null)
  const reference = referencePrice(points)
  const { claimed } = current
  return {
    historyDays, goal, lowest: low, median: mid, claimed, reference,
    doubtful: claimed !== null && reference !== null && claimed > reference * 1.05,
  }
}

// El precio de cada día a esta misma hora: así pesan los días y no las lecturas.
function daily(points: Point[], now: number) {
  let i = points.length - 1
  const prices = [points[i]!.price]
  for (let at = now - day; at >= now - 90 * day; at -= day) {
    while (i >= 0 && points[i]!.at > at) i--
    if (i < 0) break
    prices.push(points[i]!.price)
  }
  return prices
}

// El más bajo desde esa fecha, contando el que ya estaba puesto entonces.
function lowest(points: Point[], from: number) {
  let low = points.at(-1)!.price
  for (let i = points.length - 2; i >= 0 && points[i + 1]!.at > from; i--) low = Math.min(low, points[i]!.price)
  return low
}

// El más bajo de los 30 días anteriores al cambio que dejó el precio actual.
function referencePrice(points: Point[]) {
  let i = points.length - 1
  while (i > 0 && points[i - 1]!.price === points[i]!.price) i--
  const changed = points[i]!.at
  if (i === 0 || points[0]!.at > changed - 14 * day) return null
  return lowest(points.slice(0, i), changed - 30 * day)
}

function median(prices: number[]) {
  prices.sort((a, b) => a - b)
  const middle = prices.length >> 1
  return prices.length % 2 ? prices[middle]! : Math.round((prices[middle - 1]! + prices[middle]!) / 2)
}

function assess(item: Item): Assessment {
  const report = analyze(item.readings.map(r => ({ price: r.priceMinor, at: Date.parse(r.observedAt), claimed: r.claimedOriginalMinor })), item.targetPriceMinor)
  const { goal } = report
  const price = item.currentPriceMinor
  const wallet = wallets.find(w => w.id === item.walletId)
  const available = wallet ? wallet.balanceMinor - item.reserveMinor : null
  const missing = available === null || price === null ? null : Math.max(0, price - available)

  let signal: Assessment['signal']
  let reason: string
  if (item.soldOut) {
    signal = 'sold_out'
    reason = 'No queda en la tienda. Te aviso si vuelve a buen precio.'
  } else if (price === null || goal === null) {
    signal = 'learning'
    reason = price === null ? 'Todavía no he visto ningún precio.'
      : `Me faltan ${Math.max(1, 14 - report.historyDays)} días de historial para saber si ${euros(price)} es buen precio.`
  } else if (price <= goal && !missing) {
    signal = 'buy'
    reason = `Está a ${euros(price)}${wallet ? ` y en ${wallet.name} tienes ${euros(available!)}` : ', un buen precio'}.`
  } else if (price <= goal) {
    signal = 'wait_money'
    reason = `El precio es bueno, pero te faltan ${euros(missing!)} en ${wallet!.name}.`
  } else if (missing) {
    signal = 'wait_both'
    reason = `Tiene que bajar a ${euros(goal)} y te faltan ${euros(missing)} en ${wallet!.name}.`
  } else {
    signal = 'wait_price'
    reason = `Espera a que baje de ${euros(price)} a ${euros(goal)}.`
  }

  let distance = 1
  if (signal !== 'sold_out' && price !== null && goal !== null) {
    distance = Math.min(1, Math.max(0, (price - goal) / goal * 2, (missing ?? 0) / price))
  }
  return {
    signal, reason, distance: Math.round(distance * 1000) / 1000, historyDays: report.historyDays, goalPriceMinor: goal,
    lowestMinor: report.lowest, medianMinor: report.median, claimedOriginalMinor: report.claimed, referenceMinor: report.reference,
    doubtfulDiscount: report.doubtful, walletName: wallet?.name ?? null, availableMinor: available, missingMinor: missing,
  }
}

function show({ soldOut, readings, ...product }: Item): Product {
  return { ...product, assessment: assess({ ...product, soldOut, readings }) }
}

function create(state: State, name: string, createdAt: string): Item {
  const item: Item = {
    id: 'demo-' + ++state.next, status: 'watching', name, url: null, store: null, imageUrl: null, targetPriceMinor: null, walletId: null,
    reserveMinor: 0, currentPriceMinor: null, boughtPriceMinor: null, createdAt, closedAt: null, lastCheckedAt: null, lastError: null,
    soldOut: false, readings: [],
  }
  state.items.push(item)
  return item
}

function see(item: Item, priceMinor: number, source: Reading['source'], observedAt = ago(0), claimedOriginalMinor: number | null = null) {
  item.currentPriceMinor = priceMinor
  item.soldOut = false
  item.readings.push({ priceMinor, claimedOriginalMinor, source, observedAt })
}

// Avisa una sola vez por cada desbloqueo.
function evaluate(state: State, item: Item) {
  if (closed(item)) return
  const { signal, reason } = assess(item)
  if (signal === 'buy' && item.status === 'watching') {
    state.alerts.unshift({
      id: 'aviso-' + ++state.next, readAt: null, product: { id: item.id, name: item.name },
      message: reason, priceMinor: item.currentPriceMinor!, createdAt: ago(0),
    })
  }
  item.status = signal === 'buy' ? 'ready' : 'watching'
}

function seed(): State {
  const state: State = { next: 0, items: [], alerts: [] }
  for (const example of examples) {
    const item = create(state, example.name, ago(example.history[0]![0]))
    item.walletId = example.wallet
    item.reserveMinor = example.reserve ?? 0
    item.targetPriceMinor = example.target ?? null
    for (const [days, price, claimed] of example.history) see(item, price, 'demo', ago(days), claimed)
    item.soldOut = example.soldOut ?? false
    evaluate(state, item)
    if (example.closed) {
      item.status = example.closed[0]
      item.closedAt = ago(example.closed[1])
      if (item.status === 'bought') item.boughtPriceMinor = item.currentPriceMinor
    }
  }
  return state
}

function restore(): State | null {
  try {
    return JSON.parse(sessionStorage.getItem(storageKey) ?? 'null')
  } catch {
    return null
  }
}

export const demoOpen = () => restore() !== null

export function forgetDemo() {
  try { sessionStorage.removeItem(storageKey) } catch { /* Sin almacén no hay nada que olvidar. */ }
}

function invalid(text: string): never {
  throw new ApiError(422, text)
}

export function demo(): Omit<Client, 'config' | 'connect' | 'disconnect'> {
  const state = restore() ?? seed()

  function save() {
    try { sessionStorage.setItem(storageKey, JSON.stringify(state)) } catch { /* La demo sigue, pero no sobrevive a una recarga. */ }
  }
  function find(id: string) {
    return state.items.find(item => item.id === id) ?? (() => { throw new ApiError(404, 'No se ha encontrado el producto.') })()
  }
  function done(item: Item) {
    save()
    return show(item)
  }
  function configure(item: Item, data: NewProduct | ProductPatch) {
    if (data.targetPriceMinor !== undefined) item.targetPriceMinor = data.targetPriceMinor
    if (data.walletId !== undefined) item.walletId = data.walletId
    if (data.reserveMinor !== undefined) item.reserveMinor = data.reserveMinor
    evaluate(state, item)
  }
  save()

  return {
    me: async () => ({ name: 'Demo', flowtConnected: true, demo: true }),
    list: async () => state.items.map(show),
    product: async id => show(find(id)),
    async add(data: NewProduct) {
      if ('url' in data) throw new ApiError(403, 'En la demo no se leen tiendas. Prueba con un nombre y un precio.')
      if (!('priceMinor' in data)) invalid('Hace falta el precio actual.')
      const name = data.name?.trim() || invalid('Dale un nombre al producto.')
      if (!(data.priceMinor > 0)) invalid('Hace falta el precio actual.')
      const item = create(state, name, ago(0))
      see(item, data.priceMinor, 'manual')
      configure(item, data)
      return done(item)
    },
    async edit(id, patch) {
      const item = find(id)
      if (patch.name !== undefined) item.name = patch.name.trim() || invalid('Dale un nombre al producto.')
      configure(item, patch)
      return done(item)
    },
    async remove(id) {
      state.items = state.items.filter(item => item !== find(id))
      state.alerts = state.alerts.filter(alert => alert.product?.id !== id)
      save()
    },
    history: async id => state.items.find(item => item.id === id)?.readings.slice() ?? [],
    async action(id, action, priceMinor) {
      const item = find(id)
      if (action === 'check') throw new ApiError(409, 'En la demo no se leen tiendas.')
      if (action === 'resume' ? !closed(item) : closed(item)) {
        throw new ApiError(409, action === 'resume' ? 'Este producto ya se está vigilando.' : 'Este producto ya está cerrado.')
      }
      if (action === 'prices') {
        if (!(priceMinor! > 0)) invalid('Hace falta el precio actual.')
        see(item, priceMinor!, 'manual')
      } else if (action === 'resume') {
        item.status = 'watching'
        item.closedAt = item.boughtPriceMinor = null
      } else {
        item.status = action === 'buy' ? 'bought' : 'discarded'
        item.closedAt = ago(0)
        if (action === 'buy') item.boughtPriceMinor = priceMinor ?? item.currentPriceMinor
      }
      evaluate(state, item)
      return done(item)
    },
    wallets: async () => wallets,
    alerts: async () => state.alerts.map(alert => ({ ...alert })),
    async markRead() {
      for (const alert of state.alerts) alert.readAt ??= ago(0)
      save()
    },
  }
}
