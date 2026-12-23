import { test, type TestContext } from 'node:test'
import assert from 'node:assert/strict'
import type { Product } from './types.ts'

const file = new URL('./demo.ts', import.meta.url).href
let loads = 0

// Cada carga es una página nueva: el módulo empieza de cero y solo queda lo que haya en sessionStorage.
async function load() {
  const { demo } = await import(file + '?carga=' + ++loads) as typeof import('./demo.ts')
  return demo()
}

type Demo = Awaited<ReturnType<typeof load>>

function newTab() {
  const data = new Map<string, string>()
  Object.defineProperty(globalThis, 'sessionStorage', {
    configurable: true,
    value: {
      get length() { return data.size },
      key: (index: number) => [...data.keys()][index] ?? null,
      getItem: (key: string) => data.get(String(key)) ?? null,
      setItem: (key: string, value: string) => { data.set(String(key), String(value)) },
      removeItem: (key: string) => { data.delete(String(key)) },
      clear: () => data.clear(),
    } satisfies Storage,
  })
}

async function open(t: TestContext) {
  const original = Object.getOwnPropertyDescriptor(globalThis, 'sessionStorage')
  newTab()
  const network = t.mock.method(globalThis, 'fetch', async () => { throw new Error('La demo no puede usar la red.') })
  t.after(() => {
    if (original) Object.defineProperty(globalThis, 'sessionStorage', original)
    else Reflect.deleteProperty(globalThis, 'sessionStorage')
    assert.equal(network.mock.callCount(), 0, 'La demo ha llamado a fetch.')
  })
  return load()
}

const plain = (text: string) => text.replace(/\s/g, ' ')
const day = 86400000

function daysAgo(iso: string | null) {
  assert.ok(iso && !Number.isNaN(Date.parse(iso)), 'Fecha no válida: ' + iso)
  return Math.round((Date.now() - Date.parse(iso)) / day)
}

async function named(client: Demo, name: string) {
  const product = (await client.list()).find(item => item.name === name)
  assert.ok(product, 'Falta «' + name + '»')
  return product
}

async function fails(status: number, run: () => unknown) {
  await assert.rejects(async () => { await run() }, (error: unknown) => {
    assert.ok(error instanceof Error)
    assert.equal((error as Error & { status?: number }).status, status, error.message)
    assert.ok(error.message, 'El error se explica.')
    return true
  })
}

const headphones = 'Auriculares con cancelación de ruido'

// [estado, señal, motivo, precio, objetivo calculado, mínimo, mediana, «antes», referencia, disponible, falta, distancia, rebaja dudosa]
const expected: Record<string, unknown[]> = {
  [headphones]: ['ready', 'buy', 'Está a 279 € y en Caprichos tienes 320 €.', 27900, 28458, 27900, 34900, 31900, 31900, 32000, 0, 0, false],
  'Monitor 27" 1440p': ['watching', 'sold_out', 'No queda en la tienda. Te aviso si vuelve a buen precio.', 24900, 25000, 24900, 31900, null, 29900, 44000, 0, 1, false],
  'Cafetera espresso': ['watching', 'wait_money', 'El precio es bueno, pero te faltan 89 € en Casa.', 23900, 24378, 23900, 28900, 28900, 27900, 15000, 8900, .372, false],
  'Robot aspirador': ['watching', 'wait_price', 'Espera a que baje de 299 € a 284,05 €.', 29900, 28405, 29900, 29900, 44900, 29900, 54000, 0, .105, true],
  'Bici de gravel': ['watching', 'wait_both', 'Tiene que bajar a 950 € y te faltan 929 € en Caprichos.', 124900, 95000, 119900, 124900, null, 119900, 32000, 92900, .744, false],
  'Teclado mecánico': ['watching', 'learning', 'Me faltan 9 días de historial para saber si 109 € es buen precio.', 10900, null, 10900, 11900, null, null, 54000, 0, 1, false],
}

// [hucha, reserva, objetivo, [días atrás, precio, «antes»]…]
const seeds: Record<string, [string, number, number | null, [number, number, number?][]]> = {
  [headphones]: ['demo-caprichos', 0, null, [[88, 34900], [61, 32900], [40, 34900], [19, 31900], [2, 27900, 31900]]],
  'Monitor 27" 1440p': ['demo-tecnologia', 10000, 25000, [[80, 32900], [52, 29900], [30, 31900], [9, 24900]]],
  'Cafetera espresso': ['demo-casa', 0, null, [[86, 28900], [57, 27900], [33, 28900], [4, 23900, 28900]]],
  'Robot aspirador': ['demo-tecnologia', 0, null, [[89, 29900], [18, 39900], [3, 29900, 44900]]],
  'Bici de gravel': ['demo-caprichos', 0, 95000, [[75, 129900], [44, 119900], [12, 124900]]],
  'Teclado mecánico': ['demo-tecnologia', 0, null, [[5, 11900], [1, 10900]]],
  'Zapatillas de trail': ['demo-caprichos', 0, 9000, [[70, 12900], [38, 8900]]],
  'Dron con cámara': ['demo-tecnologia', 0, null, [[66, 45900], [41, 47900]]],
}

test('AETHER-DEMO-1: la demo tiene los mismos métodos que la API', async t => {
  const client = await open(t)
  const methods = ['me', 'list', 'product', 'add', 'edit', 'remove', 'history', 'action', 'wallets', 'alerts', 'markRead'] as const
  for (const name of methods) assert.equal(typeof client[name], 'function', name)
  for (const name of ['demo', 'connect', 'disconnect']) assert.equal(name in client, false, name)
  const me = await client.me()
  assert.equal(typeof me.name, 'string')
  assert.equal(me.flowtConnected, true)
})

test('AETHER-DEMO-1: enseña todas las respuestas del radar', async t => {
  const client = await open(t)
  const products = await client.list()
  assert.deepEqual(products.map(p => p.name).sort(), Object.keys(seeds).sort())
  assert.equal(new Set(products.map(p => p.id)).size, 8)
  for (const [name, values] of Object.entries(expected)) {
    const product = await named(client, name)
    const a = product.assessment
    assert.deepEqual([
      product.status, a.signal, plain(a.reason), product.currentPriceMinor, a.goalPriceMinor, a.lowestMinor, a.medianMinor,
      a.claimedOriginalMinor, a.referenceMinor, a.availableMinor, a.missingMinor, a.distance, a.doubtfulDiscount,
    ], values, name)
  }
})

test('AETHER-DEMO-1: los productos tienen la forma de la API y su hucha', async t => {
  const client = await open(t)
  for (const product of await client.list()) {
    assert.match(product.id, /^[a-z0-9_-]+$/i, 'El id va en la dirección.')
    assert.deepEqual(Object.keys(product).sort(), [
      'assessment', 'boughtPriceMinor', 'closedAt', 'createdAt', 'currentPriceMinor', 'id', 'imageUrl', 'lastCheckedAt',
      'lastError', 'name', 'reserveMinor', 'status', 'store', 'targetPriceMinor', 'url', 'walletId',
    ])
    assert.deepEqual(Object.keys(product.assessment).sort(), [
      'availableMinor', 'claimedOriginalMinor', 'distance', 'doubtfulDiscount', 'goalPriceMinor', 'historyDays', 'lowestMinor',
      'medianMinor', 'missingMinor', 'reason', 'referenceMinor', 'signal', 'walletName',
    ])
    const [wallet, reserve, target, history] = seeds[product.name]!
    assert.deepEqual([product.walletId, product.reserveMinor, product.targetPriceMinor], [wallet, reserve, target], product.name)
    assert.deepEqual([product.url, product.store, product.imageUrl, product.lastError], [null, null, null, null], product.name)
    assert.equal(product.assessment.historyDays, history[0]![0], product.name)
    assert.equal(daysAgo(product.createdAt), history[0]![0], product.name)
    assert.equal(product.assessment.walletName,
      { 'demo-caprichos': 'Caprichos', 'demo-tecnologia': 'Tecnología', 'demo-casa': 'Casa' }[wallet])
    assert.deepEqual(await client.product(product.id), product)
  }
})

test('AETHER-DEMO-1: hay un producto comprado y otro descartado', async t => {
  const client = await open(t)
  const bought = await named(client, 'Zapatillas de trail')
  assert.deepEqual([bought.status, bought.currentPriceMinor, bought.boughtPriceMinor, daysAgo(bought.closedAt)], ['bought', 8900, 8900, 37])
  const discarded = await named(client, 'Dron con cámara')
  assert.deepEqual([discarded.status, discarded.currentPriceMinor, discarded.boughtPriceMinor, daysAgo(discarded.closedAt)], ['discarded', 47900, null, 20])
})

test('AETHER-DEMO-1: cada producto tiene su historial, del más antiguo al más nuevo', async t => {
  const client = await open(t)
  for (const [name, [, , , history]] of Object.entries(seeds)) {
    const readings = await client.history((await named(client, name)).id)
    assert.deepEqual(readings.map(r => [daysAgo(r.observedAt), r.priceMinor, r.claimedOriginalMinor, r.source]),
      history.map(([days, price, claimed]) => [days, price, claimed ?? null, 'demo']), name)
  }
})

test('AETHER-DEMO-1: tiene huchas y avisos ficticios', async t => {
  const client = await open(t)
  assert.deepEqual(await client.wallets(), [
    { id: 'demo-caprichos', name: 'Caprichos', balanceMinor: 32000 },
    { id: 'demo-tecnologia', name: 'Tecnología', balanceMinor: 54000 },
    { id: 'demo-casa', name: 'Casa', balanceMinor: 15000 },
  ])
  const alerts = await client.alerts()
  const rows = alerts.map(a => [a.product?.name, plain(a.message), a.priceMinor, a.readAt]).sort()
  assert.deepEqual(rows, [
    [headphones, 'Está a 279 € y en Caprichos tienes 320 €.', 27900, null],
    ['Zapatillas de trail', 'Está a 89 € y en Caprichos tienes 320 €.', 8900, null],
  ])
  for (const alert of alerts) {
    assert.deepEqual(Object.keys(alert).sort(), ['createdAt', 'id', 'message', 'priceMinor', 'product', 'readAt'])
    assert.equal(alert.product?.id, (await named(client, alert.product!.name)).id)
    daysAgo(alert.createdAt)
  }
})

test('AETHER-DEMO-1: añadir a mano a buen precio avisa, y los avisos se marcan como leídos', async t => {
  const client = await open(t)
  const product = await client.add({ name: 'Silla', priceMinor: 9000, targetPriceMinor: 9500 })
  assert.deepEqual([product.name, product.status, product.currentPriceMinor, product.targetPriceMinor, product.walletId, product.reserveMinor],
    ['Silla', 'ready', 9000, 9500, null, 0])
  assert.deepEqual([product.assessment.signal, plain(product.assessment.reason)], ['buy', 'Está a 90 €, un buen precio.'])
  assert.deepEqual([product.assessment.walletName, product.assessment.availableMinor, product.assessment.missingMinor], [null, null, null])
  assert.equal(daysAgo(product.createdAt), 0)
  assert.equal((await client.list()).length, 9)
  assert.deepEqual(await client.product(product.id), product)
  const readings = await client.history(product.id)
  assert.deepEqual(readings.map(r => [r.priceMinor, r.claimedOriginalMinor, r.source, daysAgo(r.observedAt)]), [[9000, null, 'manual', 0]])

  assert.equal((await client.alerts()).length, 3)
  await client.markRead()
  const alerts = await client.alerts()
  assert.equal(alerts.length, 3)
  assert.ok(alerts.every(alert => alert.readAt && !Number.isNaN(Date.parse(alert.readAt))))
  await client.add({ name: 'Mesa', priceMinor: 9000, targetPriceMinor: 9500 })
  assert.deepEqual((await client.alerts()).filter(alert => !alert.readAt).map(alert => alert.product?.name), ['Mesa'])
})

test('AETHER-DEMO-1: añadir a mano sin objetivo aún no sabe si es buen precio', async t => {
  const client = await open(t)
  const { status, assessment } = await client.add({ name: 'Silla', priceMinor: 9000 })
  assert.deepEqual([status, assessment.signal, plain(assessment.reason), assessment.goalPriceMinor],
    ['watching', 'learning', 'Me faltan 14 días de historial para saber si 90 € es buen precio.', null])
  assert.equal((await client.alerts()).length, 2)
})

test('AETHER-DEMO-1: la hucha y la reserva cuentan', async t => {
  const client = await open(t)
  const product = await client.add({ name: 'Silla', priceMinor: 9000, targetPriceMinor: 9500, walletId: 'demo-casa', reserveMinor: 10000 })
  assert.deepEqual([product.status, product.assessment.signal, plain(product.assessment.reason), product.assessment.availableMinor, product.assessment.missingMinor],
    ['watching', 'wait_money', 'El precio es bueno, pero te faltan 40 € en Casa.', 5000, 4000])
  assert.equal((await client.alerts()).length, 2)
  const freed = await client.edit(product.id, { reserveMinor: 0 })
  assert.deepEqual([freed.status, freed.assessment.signal], ['ready', 'buy'])
  assert.equal((await client.alerts()).length, 3)
})

test('AETHER-DEMO-1: rechaza un enlace porque no visita tiendas', async t => {
  const client = await open(t)
  await fails(403, () => client.add({ url: 'https://example.com/x' }))
  assert.equal((await client.list()).length, 8)
})

test('AETHER-DEMO-1: valida lo que se añade', async t => {
  const client = await open(t)
  for (const data of [{}, { name: 'Sin precio' }, { name: ' ', priceMinor: 100 }, { name: 'X', priceMinor: -1 }]) {
    await fails(422, () => client.add(data as Parameters<typeof client.add>[0]))
  }
  assert.equal((await client.list()).length, 8)
})

test('AETHER-DEMO-1: editar el objetivo reevalúa y no deja tocar el estado', async t => {
  const client = await open(t)
  const { id, status } = await client.add({ name: 'Silla', priceMinor: 9000, targetPriceMinor: 8000 })
  assert.equal(status, 'watching')
  assert.equal((await client.edit(id, { targetPriceMinor: 9000 })).status, 'ready')
  const edited = await client.edit(id, { targetPriceMinor: 100, status: 'bought', currentPriceMinor: 1 } as Parameters<typeof client.edit>[1])
  assert.deepEqual([edited.status, edited.currentPriceMinor, edited.targetPriceMinor], ['watching', 9000, 100])
  assert.equal((await client.edit(id, { targetPriceMinor: null })).targetPriceMinor, null)
  await fails(422, () => client.edit(id, { name: '' }))
  assert.equal((await client.product(id)).name, 'Silla')
  assert.equal((await client.edit(id, { name: 'Sillón' })).name, 'Sillón')
  assert.equal((await client.product(id)).name, 'Sillón')
})

test('AETHER-DEMO-1: apuntar un precio cambia la respuesta', async t => {
  const client = await open(t)
  const { id } = await named(client, 'Robot aspirador')
  const product = await client.action(id, 'prices', 28000)
  assert.deepEqual([product.status, product.currentPriceMinor, product.assessment.signal, product.assessment.doubtfulDiscount], ['ready', 28000, 'buy', false])
  const readings = await client.history(id)
  assert.equal(readings.length, 4)
  assert.deepEqual([readings[3]!.priceMinor, readings[3]!.source], [28000, 'manual'])
  assert.deepEqual((await client.alerts()).filter(a => a.product?.id === id).map(a => a.priceMinor), [28000])

  const monitor = await client.action((await named(client, 'Monitor 27" 1440p')).id, 'prices', 24000)
  assert.equal(monitor.assessment.signal, 'buy', 'Un precio nuevo quiere decir que ya no está agotado.')
})

test('AETHER-DEMO-1: comprar, volver a vigilar y descartar', async t => {
  const client = await open(t)
  const { id } = await client.add({ name: 'Silla', priceMinor: 9000 })
  await fails(409, () => client.action(id, 'resume'))
  const bought = await client.action(id, 'buy', 8500)
  assert.deepEqual([bought.status, bought.boughtPriceMinor, bought.currentPriceMinor, daysAgo(bought.closedAt)], ['bought', 8500, 9000, 0])
  await fails(409, () => client.action(id, 'buy'))
  await fails(409, () => client.action(id, 'discard'))
  await fails(409, () => client.action(id, 'prices', 100))
  assert.equal((await client.product(id)).boughtPriceMinor, 8500)

  const resumed = await client.action(id, 'resume')
  assert.deepEqual([resumed.status, resumed.boughtPriceMinor, resumed.closedAt], ['watching', null, null])
  const discarded = await client.action(id, 'discard')
  assert.deepEqual([discarded.status, discarded.boughtPriceMinor, daysAgo(discarded.closedAt)], ['discarded', null, 0])
  await client.action(id, 'resume')
  assert.equal((await client.action(id, 'buy')).boughtPriceMinor, 9000, 'Sin importe vale el último precio.')
})

test('AETHER-DEMO-1: sin tienda no hay nada que leer', async t => {
  const client = await open(t)
  const { id } = await named(client, headphones)
  await fails(409, () => client.action(id, 'check'))
})

test('AETHER-DEMO-1: borrar quita el producto, su historial y sus avisos', async t => {
  const client = await open(t)
  const { id } = await named(client, headphones)
  assert.equal(await client.remove(id), undefined)
  assert.equal((await client.list()).length, 7)
  assert.deepEqual((await client.alerts()).map(alert => alert.product?.name), ['Zapatillas de trail'])
  assert.deepEqual(await client.history(id), [])
  await fails(404, () => client.product(id))
  await fails(404, () => client.edit(id, { name: 'Otra' }))
  await fails(404, () => client.action(id, 'buy'))
})

test('AETHER-DEMO-1: lo hecho sigue al recargar la pestaña y no pasa a otra', async t => {
  const first = await open(t)
  const added = await first.add({ name: 'Silla', priceMinor: 9000, targetPriceMinor: 9500 })
  const robot = await named(first, 'Robot aspirador')
  await first.edit(robot.id, { name: 'Robot nuevo' })
  await first.action((await named(first, 'Cafetera espresso')).id, 'discard')
  await first.remove((await named(first, 'Bici de gravel')).id)
  await first.markRead()

  const second = await load()
  const names = (products: Product[]) => products.map(p => [p.id, p.name, p.status]).sort()
  assert.deepEqual(names(await second.list()), names(await first.list()))
  assert.equal((await second.list()).length, 8)
  assert.equal((await second.product(added.id)).assessment.signal, 'buy')
  assert.equal((await second.product(robot.id)).name, 'Robot nuevo')
  assert.equal((await named(second, 'Cafetera espresso')).status, 'discarded')
  assert.deepEqual((await second.history(added.id)).map(r => r.priceMinor), [9000])
  assert.equal((await second.alerts()).length, 3)
  assert.ok((await second.alerts()).every(alert => alert.readAt))

  newTab()
  const other = await load()
  assert.deepEqual((await other.list()).map(p => p.name).sort(), Object.keys(seeds).sort())
  assert.equal((await other.alerts()).filter(alert => alert.readAt).length, 0)
})
