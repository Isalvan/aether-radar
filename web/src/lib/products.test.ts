import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { changes, groupProducts, hasResult, newProduct, safeUrl } from './products.ts'
import { route, detailLink } from './routes.ts'
import type { Product } from './types.ts'

const products: Product[] = JSON.parse(readFileSync(new URL('../../docs/ejemplos/products.json', import.meta.url), 'utf8'))
const monitor = products[1]!
const fields = { name: monitor.name, target: '250', wallet: 'demo-tecnologia', reserve: '100' }

test('prioriza la señal, excluye cerrados y ordena por cercanía sin modificar la respuesta', () => {
  const snapshot = structuredClone(products)
  const { ready, waiting, archive, saved } = groupProducts(products)
  assert.deepEqual(ready, [products[0]])
  assert.deepEqual(waiting.map(p => p.assessment.distance), [.105, .232, .372, .744, 1])
  assert.deepEqual(archive.map(p => p.status), ['discarded', 'bought'])
  assert.equal(saved, 47900)
  assert.deepEqual(snapshot, products)
  const pending: Product = { ...products[0]!, assessment: { ...monitor.assessment, signal: 'money_unknown' } }
  assert.deepEqual(groupProducts([pending]).waiting, [pending])
  assert.equal(groupProducts([{ ...monitor, status: 'discarded', currentPriceMinor: null }]).saved, 0)
  assert.deepEqual(groupProducts([]), { ready: [], waiting: [], archive: [], saved: 0 })
})

test('los dos modos de alta son excluyentes y la reserva requiere hucha', () => {
  assert.deepEqual(newProduct(fields, { link: 'https://tienda.es/ficha' }), {
    url: 'https://tienda.es/ficha', targetPriceMinor: 25000, walletId: 'demo-tecnologia', reserveMinor: 10000,
  })
  const name = 'x'.repeat(200)
  assert.deepEqual(newProduct({ ...fields, name: ' ' + name, wallet: '', target: '' }, { price: '1.029,99' }), {
    name, priceMinor: 102999,
  })
  assert.throws(() => newProduct(fields, { link: 'javascript:example()' }))
  assert.throws(() => newProduct({ ...fields, name: ' ' }, { price: '10' }))
  assert.throws(() => newProduct(fields, { price: '3,500' }))
  assert.throws(() => newProduct({ ...fields, target: '-1' }, { price: '10' }))
})

test('PATCH conserva los campos sin cambios, incluidos los de una hucha no disponible', () => {
  assert.deepEqual(changes(monitor, fields), {})
  assert.deepEqual(changes(monitor, { ...fields, name: '  Mi monitor  ' }), { name: 'Mi monitor' })
  assert.deepEqual(changes(monitor, { ...fields, wallet: '', target: '' }), {
    walletId: null, targetPriceMinor: null, reserveMinor: 0,
  })
  assert.deepEqual(changes(monitor, { ...fields, reserve: '' }), { reserveMinor: 0 })
})

test('detecta el fin de una lectura aunque el precio no cambie', () => {
  assert.equal(hasResult(monitor, { ...monitor }), false)
  assert.equal(hasResult(monitor, { ...monitor, lastError: 'Lectura fallida' }), true)
  assert.equal(hasResult(monitor, { ...monitor, lastCheckedAt: monitor.createdAt }), true)
  assert.equal(hasResult(monitor, { ...monitor, currentPriceMinor: 19900 }), true)
})

test('solo muestra imágenes HTTPS y enlaces de tienda HTTP(S)', () => {
  for (const url of [null, '', 'javascript:alert()', 'data:text/plain,hola', '//x.es', 'https://', 'https://a:b@x.es/']) {
    assert.equal(safeUrl(url), null)
  }
  assert.equal(safeUrl('http://tienda.es/'), 'http://tienda.es/')
  assert.equal(safeUrl('http://tienda.es/', true), null)
  assert.equal(safeUrl('https://tienda.es/img.jpg', true), 'https://tienda.es/img.jpg')
})

test('la ficha y las secciones tienen rutas reproducibles sin aceptar rutas arbitrarias', () => {
  assert.deepEqual(route(detailLink(monitor.id)), { page: 'radar', id: monitor.id })
  assert.deepEqual(route('#cerrados'), { page: 'cerrados' })
  assert.deepEqual(route('#producto/../me'), { page: 'radar' })
  assert.deepEqual(route(''), { page: 'radar' })
})
