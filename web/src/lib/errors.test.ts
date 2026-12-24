import { test, type TestContext } from 'node:test'
import assert from 'node:assert/strict'
import { captureException, flush, getCurrentScope } from '@sentry/browser'
import { startErrors } from './errors.ts'

// Reglas AETHER-ERRORES-1 y 2 del vault (15 Comportamiento/Aether/Aether - Errores.md).
const DSN = 'https://0123456789abcdef0123456789abcdef@o1.ingest.de.sentry.io/1'

// Sentry se queda con el primer fetch que ve: todas las pruebas comparten la lista.
const bodies: string[] = []

function browser(t: TestContext, demo = false) {
  bodies.length = 0
  const globals = {
    window: globalThis,
    document: undefined,
    location: new URL('https://radar.example.com/?url=https://tienda.example/silla#producto/0190aaaa-1'),
    sessionStorage: { getItem: () => demo ? '{}' : null },
    fetch: async (_: string, { body }: { body: string | Uint8Array }) => {
      bodies.push(typeof body === 'string' ? body : new TextDecoder().decode(body))
      return new Response('{}')
    },
  }
  const before = Object.keys(globals).map(name => [name, Object.getOwnPropertyDescriptor(globalThis, name)] as const)
  for (const [name, value] of Object.entries(globals)) Object.defineProperty(globalThis, name, { value, configurable: true, writable: true })
  t.after(() => {
    getCurrentScope().setClient(undefined)
    for (const [name, descriptor] of before) {
      if (descriptor) Object.defineProperty(globalThis, name, descriptor)
      else Reflect.deleteProperty(globalThis, name)
    }
  })
  return async (...errors: unknown[]) => {
    for (const error of errors) captureException(error)
    await flush(1000)
    return bodies.map(body => JSON.parse(body.split('\n')[2] ?? ''))
  }
}

test('AETHER-ERRORES-1: sin clave no se avisa', async t => {
  const report = browser(t)
  startErrors(undefined)
  assert.deepEqual(await report(new TypeError('x is not a function')), [])
})

test('AETHER-ERRORES-1: la demo no avisa', async t => {
  const report = browser(t, true)
  startErrors(DSN)
  assert.deepEqual(await report(new TypeError('x is not a function')), [])
})

test('AETHER-ERRORES-2: dice dónde está el fallo, sin precios, enlaces ni correos', async t => {
  const report = browser(t)
  startErrors(DSN, 'radar-1')
  const [event, own] = await report(
    new TypeError("Cannot read properties of undefined (reading 'name')"),
    new Error('Silla a 1.234,56 € para ana@example.com'),
  )
  assert.equal(event.release, 'radar-1')
  assert.equal(event.exception.values[0].value, "Cannot read properties of undefined (reading 'name')")
  assert.ok(event.exception.values[0].stacktrace.frames.length > 0)
  assert.equal(event.request.url, 'https://radar.example.com/#producto')
  assert.equal(event.sdk.settings.infer_ip, 'never')
  assert.equal(own.exception.values[0].value, '[filtrado]')
  assert.doesNotMatch(JSON.stringify([event, own]), /1\.234|ana@example|tienda|0190aaaa/)
})

test('no gasta el cupo con cortes de red ni con fallos en bucle', async t => {
  const report = browser(t)
  startErrors(DSN)
  assert.deepEqual(await report(new TypeError('Failed to fetch')), [])
  const loop = Array.from({ length: 30 }, (_, i) => Object.assign(new Error('x'), { name: 'Error' + String.fromCharCode(97 + i) }))
  assert.equal((await report(...loop)).length, 10)
})
