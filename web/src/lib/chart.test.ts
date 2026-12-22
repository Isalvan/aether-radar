import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { chart, chartHeight, goalPosition, move, nearest, priceScale } from './chart.ts'
import type { Reading } from './types.ts'

const prices: Reading[] = JSON.parse(readFileSync(new URL('../../docs/ejemplos/prices.json', import.meta.url), 'utf8'))
const refs = { goalPriceMinor: null, lowestMinor: null, medianMinor: null }
const today = Date.parse('2026-12-22T09:02:11Z')

test('las marcas son euros enteros redondos, equidistantes y abarcan los extremos', () => {
  for (const [min, max] of [[0, 5], [34153, 34153], [1, 200], [124900, 129998], [1251, 9999999]] as const) {
    const { ticks, low, high } = priceScale(min, max)
    assert.ok(ticks.length >= 5 && ticks.length <= 7)
    assert.ok(low >= 0 && low <= min && high >= max)
    const step = ticks[0]!.value - ticks[1]!.value
    assert.match(String(step / 100), /^[125]0*$/)
    for (const [i, tick] of ticks.entries()) {
      assert.equal(tick.value % step, 0)
      assert.equal(tick.value, high - step * i)
      assert.ok(tick.y > 0 && tick.y < chartHeight)
    }
  }
})

test('una lectura o una diferencia de cinco céntimos dejan margen a ambos lados', () => {
  const first = prices[0]!
  const one = chart([first], 280, refs, null)
  assert.ok(one.high - one.low >= first.priceMinor * .1)
  assert.ok(one.points[0]!.y > chartHeight / 4 && one.points[0]!.y < 3 * chartHeight / 4)
  assert.equal(one.points[0]!.x, 140)
  const five = chart([first, { ...first, priceMinor: first.priceMinor + 5 }], 280, refs, null)
  assert.ok(Math.abs(five.points[0]!.y - five.points[1]!.y) < 1)
  const cheap = priceScale(95, 100)
  assert.ok(cheap.high - cheap.low >= 400)
})

test('el último precio abierto llega hasta hoy sin inventar otra observación', () => {
  for (const readings of [prices, [prices[0]!]]) {
    const result = chart(readings, 320, refs, today)
    assert.equal(result.end, today)
    assert.equal(result.points.length, readings.length)
    assert.ok(result.extension && result.last)
    assert.equal(result.extension.x, 308)
    assert.equal(result.extension.y, result.last.y)
    assert.ok(result.last.x < result.extension.x)
    assert.equal(nearest(result.points, 320), readings.length - 1)
    assert.equal(result.points[0]!.x, 12)
  }
})

test('los productos cerrados acaban en la última lectura, con escala temporal real', () => {
  const { points, end, extension, path, target } = chart(prices, 320, { ...refs, goalPriceMinor: 28405 }, null)
  assert.equal(end, Date.parse(prices.at(-1)!.observedAt))
  assert.equal(extension, null)
  assert.equal(points.at(-1)!.x, 308)
  assert.ok(points[1]!.x > 240)
  assert.ok(points[1]!.y < points[0]!.y)
  assert.ok(target! > points[0]!.y && target! < chartHeight)
  assert.ok(path.startsWith('M12,') && path.includes('H308V'))
  assert.equal(nearest(points, -5), 0)
  assert.equal(nearest(points, 260), 1)
  assert.equal(nearest(points, 330), 2)
})

test('sin datos, precio constante y fechas repetidas', () => {
  const empty = chart([], 320, refs, today)
  assert.deepEqual(empty.points, [])
  assert.equal(empty.extension, null)
  const first = prices[0]!
  const same = chart([first, first], 320, { ...refs, goalPriceMinor: first.priceMinor }, null)
  assert.equal(same.target, same.points[0]!.y)
  assert.equal(same.points[0]!.y, same.points[1]!.y)
  assert.ok(same.points[1]!.x > same.points[0]!.x)
})

test('incluye el mínimo y el precio habitual aunque queden fuera de las lecturas', () => {
  const result = chart(prices, 250, { ...refs, lowestMinor: 20000, medianMinor: 45000 }, null)
  assert.ok(result.low <= 20000 && result.high >= 45000)
  assert.ok(result.median! < result.points[1]!.y)
  assert.ok(result.lowest! > result.points[0]!.y)
  assert.equal(result.target, null)
})

test('el rótulo cabe en un eje estrecho y evita la línea del objetivo y el precio', () => {
  const narrow = chart(prices, 210, { ...refs, goalPriceMinor: 28405 }, today)
  const pos = goalPosition(narrow, 210, 206, 36)
  assert.ok(pos)
  assert.ok(pos.left >= 0 && pos.left + 206 <= 210)
  assert.ok(pos.top >= 0 && pos.top + 36 <= chartHeight)
  assert.ok(pos.top + 36 < narrow.target! || pos.top > narrow.target!)
  assert.ok(pos.top > narrow.points[0]!.y)
  // Una subida que cruza el rótulo completo obliga a continuar la guía por el margen.
  const dense = chart(prices, 210, { ...refs, goalPriceMinor: 35000 }, today)
  assert.equal(goalPosition(dense, 210, 206, 36), null)
})

test('navegación por teclado limitada al intervalo', () => {
  assert.equal(move('Home', 2, 3), 0)
  assert.equal(move('End', 0, 3), 2)
  assert.equal(move('ArrowLeft', 0, 3), 0)
  assert.equal(move('ArrowRight', 1, 3), 2)
  assert.equal(move('ArrowUp', 2, 3), 2)
  assert.equal(move('ArrowDown', 2, 3), 1)
  assert.equal(move('Tab', 2, 3), null)
})
