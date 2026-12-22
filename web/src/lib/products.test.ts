import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { ago, changes, date, groupProducts, hasResult, matches, newProduct, safeUrl } from './products.ts'
import { route, detailLink, sharedLink } from './routes.ts'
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

test('las fechas recientes se leen en relativo y las demás con su día', () => {
  const now = new Date(2026, 11, 22, 10, 0).getTime()
  const at = (...time: [number, number, number, number, number]) => new Date(...time).toISOString()
  assert.equal(ago(new Date(now + 5000).toISOString(), now), 'ahora mismo')
  assert.equal(ago(at(2026, 11, 22, 9, 35), now), 'hace 25 minutos')
  assert.equal(ago(at(2026, 11, 21, 20, 0), now), 'hace 14 horas')
  assert.equal(ago(at(2026, 11, 21, 9, 0), now), 'ayer')
  assert.equal(ago(at(2026, 11, 19, 23, 0), now), 'hace 3 días')
  assert.equal(ago(at(2026, 11, 1, 9, 0), now), date(at(2026, 11, 1, 9, 0)))
})

test('la búsqueda ignora tildes, mayúsculas y el orden de las palabras', () => {
  const item = { ...monitor, name: 'Cámara réflex Canon', store: 'Fnac' }
  assert.ok(matches(item, 'canon CAMARA'))
  assert.ok(matches(item, 'fnac'))
  assert.ok(!matches(item, 'canon nikon'))
})

test('al compartir se encuentra el enlace aunque llegue dentro del texto', () => {
  assert.equal(sharedLink('?title=Oferta&text=' + encodeURIComponent('Mira esto https://tienda.es/p?id=2 de Tienda')), 'https://tienda.es/p?id=2')
  assert.equal(sharedLink('?url=https%3A%2F%2Fa.es&text=https%3A%2F%2Fb.es'), 'https://a.es')
  assert.equal(sharedLink('?text=' + encodeURIComponent('Mira (https://tienda.es/p/123).')), 'https://tienda.es/p/123')
  assert.equal(sharedLink('?text=' + encodeURIComponent('https://tienda.es/p_(azul).')), 'https://tienda.es/p_(azul)')
  assert.equal(sharedLink('?text=javascript:alert(1)'), '')
  assert.equal(sharedLink(''), '')
})
