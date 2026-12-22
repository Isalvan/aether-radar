import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { api, ApiError, offline } from './api.ts'

test('la demo no envía token ni cuerpo', async t => {
  const example = readFileSync(new URL('../../docs/ejemplos/demo.json', import.meta.url), 'utf8')
  t.mock.method(globalThis, 'fetch', async (url: string, init: RequestInit) => {
    assert.equal(url, '/api/demo')
    assert.equal(init.method, 'POST')
    assert.deepEqual(init.headers, { Accept: 'application/json' })
    assert.equal(init.body, undefined)
    return new Response(example, { status: 201 })
  })
  assert.deepEqual(await api().demo(), JSON.parse(example))
})

test('envía importes en céntimos, usa merge patch y admite respuestas vacías y diferidas', async t => {
  const calls: unknown[] = []
  t.mock.method(globalThis, 'fetch', async (url: string, init: RequestInit) => {
    const headers = new Headers(init.headers)
    assert.equal(headers.get('Authorization'), 'Bearer personal')
    assert.equal(headers.get('Accept'), 'application/json')
    assert.equal(init.redirect, 'error')
    calls.push([init.method, url, headers.get('Content-Type'), init.body])
    return url.endsWith('/check') ? Response.json({ id: 'a' }, { status: 202 }) : new Response(null, { status: 204 })
  })
  const client = api('personal')
  await client.edit('a', { walletId: null })
  await client.action('a', 'prices', 1280)
  await client.action('a', 'buy', 990)
  assert.deepEqual(await client.action('a', 'check'), { id: 'a' })
  await client.markRead()
  await client.connect('lectura')
  await client.disconnect()
  await client.remove('a')
  assert.deepEqual(calls, [
    ['PATCH', '/api/products/a', 'application/merge-patch+json', '{"walletId":null}'],
    ['POST', '/api/products/a/prices', 'application/json', '{"priceMinor":1280}'],
    ['POST', '/api/products/a/buy', 'application/json', '{"priceMinor":990}'],
    ['POST', '/api/products/a/check', null, undefined],
    ['POST', '/api/alerts/read', null, undefined],
    ['PUT', '/api/flowt-connection', 'application/json', '{"token":"lectura"}'],
    ['DELETE', '/api/flowt-connection', null, undefined],
    ['DELETE', '/api/products/a', null, undefined],
  ])
})

test('el 401 sin cuerpo caduca la sesión y el 424 solo afecta a Flowt', async t => {
  let expired = 0
  let status = 424
  t.mock.method(globalThis, 'fetch', async () => new Response(null, { status }))
  const client = api('personal', undefined, () => expired++)
  await assert.rejects(client.wallets(), e => e instanceof ApiError && e.status === 424 && /Flowt/.test(e.message))
  assert.equal(expired, 0)
  status = 401
  await assert.rejects(client.me(), e => e instanceof ApiError && e.status === 401)
  assert.equal(expired, 1)
})

test('presenta los mensajes de validación, los límites y los errores de red sin volcar un 5xx', async t => {
  const example = readFileSync(new URL('../../docs/ejemplos/error-422.json', import.meta.url), 'utf8')
  const responses = [
    new Response(example, { status: 422 }),
    Response.json({ detail: 'Espera cinco minutos.' }, { status: 429 }),
    Response.json({ detail: 'stacktrace' }, { status: 500 }),
  ]
  t.mock.method(globalThis, 'fetch', async () => {
    const response = responses.shift()
    if (response) return response
    throw new TypeError('fetch failed')
  })
  const client = api('personal')
  await assert.rejects(client.list(), { message: 'Sin enlace, hace falta el precio actual.' })
  await assert.rejects(client.list(), { message: 'Espera cinco minutos.' })
  await assert.rejects(client.list(), /El radar no responde/)
  await assert.rejects(client.list(), { message: offline })
})
