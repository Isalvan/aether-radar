import { test, type TestContext } from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { registerHooks } from 'node:module'
import { compileModule } from 'svelte/compiler'
import { transformWithOxc } from 'vite'
import { ApiError } from './api.ts'
import type { Product } from './types.ts'

// Node elimina los tipos de .ts, pero las runas requieren la transformación
// de Svelte. Solo se transforma el módulo de estado y se conserva en memoria.
const file = new URL('./radar.svelte.ts', import.meta.url)
const js = await transformWithOxc(readFileSync(file, 'utf8'), file.pathname, { lang: 'ts', target: 'esnext' })
const moduleCode = compileModule(js.code, { filename: file.pathname, generate: 'client' })
const hook = registerHooks({
  load(url, context, next) {
    if (url !== file.href) return next(url, context)
    return { format: 'module', source: moduleCode.js.code, shortCircuit: true }
  },
})
const { Radar } = await import('./radar.svelte.ts')
hook.deregister()

function fixture(name: string) {
  return JSON.parse(readFileSync(new URL('../../docs/ejemplos/' + name + '.json', import.meta.url), 'utf8'))
}

function setup(t: TestContext) {
  const radar = new Radar(fixture('me'), 'test', () => assert.fail('Sesión caducada'))
  radar.client.list = async () => fixture('products')
  radar.client.alerts = async () => fixture('alerts')
  radar.client.wallets = async () => fixture('wallets')
  t.after(() => radar.destroy())
  return radar
}

function timers(t: TestContext) {
  let index = 0
  const queue: (() => Promise<void>)[] = []
  t.mock.method(globalThis, 'setTimeout', (run: () => Promise<void>) => {
    queue.push(run)
    return ++index
  })
  return async () => {
    const next = queue.shift()
    assert.ok(next, 'Falta una consulta programada')
    await next()
  }
}

test('la caída de Flowt no bloquea la lista ni los avisos', async t => {
  const radar = setup(t)
  await Promise.all([radar.loadProducts(), radar.loadAlerts(), radar.loadWallets()])
  assert.equal(radar.wallets.length, 3)
  radar.client.wallets = async () => { throw new ApiError(424, '') }
  await radar.loadWallets()
  assert.match(radar.walletError, /Flowt no responde/)
  assert.equal(radar.wallets.length, 0)
  assert.equal(radar.products.length, 8)
  assert.equal(radar.unread, 2)
})

test('una respuesta de lista atrasada no revierte la edición', async t => {
  const radar = setup(t)
  const updated: Product = { ...fixture('products')[0], name: 'Nombre editado' }
  const old = Promise.withResolvers<Product[]>()
  radar.client.list = () => old.promise
  const request = radar.loadProducts()
  radar.client.list = async () => [updated]
  radar.update(updated)
  old.resolve(fixture('products'))
  await request
  assert.deepEqual(radar.products, [updated])
  assert.equal(radar.loading, false)
})

test('vuelve a consultar la tienda hasta que cambia la última lectura', async t => {
  const radar = setup(t)
  await radar.loadProducts()
  const next = timers(t)
  const first = radar.products[0]!
  radar.client.product = async () => first
  radar.poll(first)
  await next()
  assert.deepEqual(radar.checking, [first.id])
  const result = { ...first, lastCheckedAt: first.createdAt, currentPriceMinor: 24300 }
  radar.client.product = async () => result
  await next()
  assert.deepEqual(radar.products[0], result)
  assert.deepEqual(radar.checking, [])
})

test('limita la espera y descarta resultados tardíos después de borrar', async t => {
  const radar = setup(t)
  await radar.loadProducts()
  const next = timers(t)
  const first = radar.products[0]!
  radar.client.product = async () => first
  radar.poll(first)
  for (let i = 0; i < 10; i++) await next()
  assert.match(radar.checkError[first.id]!, /tarda/)
  assert.deepEqual(radar.checking, [])
  const delayed = Promise.withResolvers<Product>()
  radar.client.product = async () => delayed.promise
  radar.client.remove = async () => {}
  radar.poll(first)
  const pending = next()
  await radar.remove(first.id)
  delayed.resolve({ ...first, lastCheckedAt: first.createdAt })
  await pending
  assert.ok(!radar.products.some(p => p.id === first.id))
  assert.deepEqual(radar.checking, [])
})
