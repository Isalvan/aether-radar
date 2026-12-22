import type { Assessment, Reading } from './types.ts'

export const chartHeight = 264
const edge = 12

type References = Pick<Assessment, 'goalPriceMinor' | 'lowestMinor' | 'medianMinor'>
type Point = { x: number, y: number }

// Marcas en euros enteros, con pasos de 1, 2 o 5 por una potencia de diez.
// Incluimos las referencias y dejamos como mínimo un 10 % de recorrido o 4 €.
export function priceScale(min: number, max: number) {
  const centre = (max + min) / 2
  const span = Math.max(max - min, centre / 10, 400)
  const rawStep = Math.max(100, span / 5)
  const magnitude = 10 ** Math.floor(Math.log10(rawStep))
  const step = [1, 2, 5, 10].find(n => n * magnitude >= rawStep)! * magnitude
  const bottom = Math.floor(min / step)
  const top = Math.ceil(max / step)
  const count = Math.max(4, top - bottom, Math.ceil(span / step))
  const first = Math.max(0, Math.min(bottom, Math.round(centre / step - count / 2)))
  const low = first * step
  const high = (first + count) * step
  const y = (price: number) => edge + (high - price) / (high - low) * (chartHeight - 2 * edge)
  const ticks = Array.from({ length: count + 1 }, (_, i) => {
    const value = high - i * step
    return { value, y: y(value) }
  })
  return { low, high, ticks, y }
}

export function chart(readings: Reading[], width: number, refs: References, endAt: number | null = null) {
  let min = Infinity
  let max = -Infinity
  function include(price: number | null) {
    if (price === null) return
    min = Math.min(min, price)
    max = Math.max(max, price)
  }
  for (const entry of readings) include(entry.priceMinor)
  include(refs.goalPriceMinor)
  include(refs.lowestMinor)
  include(refs.medianMinor)
  const { low, high, ticks, y } = priceScale(min === Infinity ? 0 : min, max === -Infinity ? 0 : max)
  const time = readings.map(r => Date.parse(r.observedAt))
  const start = time[0] ?? 0
  const lastTime = time.at(-1) ?? start
  const end = endAt === null ? lastTime : Math.max(lastTime, endAt)
  const duration = end - start
  const points = readings.map((r, i) => {
    const t = duration ? (time[i]! - start) / duration : readings.length > 1 ? i / (readings.length - 1) : .5
    return { x: edge + t * (width - 2 * edge), y: y(r.priceMinor) }
  })
  // El tramo hasta hoy no crea una lectura, ni interviene en la tabla o el selector.
  const last = points.at(-1)
  const extension = last && end > lastTime ? { x: width - edge, y: last.y } : null
  const path = points.map(({ x, y }, i) => i ? `H${x}V${y}` : `M${x},${y}`).join('')
  const fill = points.length > 1 ? path + `V${chartHeight}H${edge}Z` : ''
  const level = (value: number | null) => value === null ? null : y(value)
  return {
    points, last, extension, end, path, fill, low, high, ticks,
    target: level(refs.goalPriceMinor),
    lowest: level(refs.lowestMinor),
    median: level(refs.medianMinor),
  }
}

// Busca un hueco junto al objetivo usando el tamaño real del texto. Si el trazado
// cruza todo el ancho, se prolonga la guía por el margen hasta el rótulo exterior.
export function goalPosition(plot: ReturnType<typeof chart>, width: number, labelWidth: number, labelHeight: number) {
  if (plot.target === null || !labelWidth || !labelHeight) return null
  const gap = 11
  for (const top of [plot.target - labelHeight - gap, plot.target + gap]) {
    const bottom = top + labelHeight
    if (top < 0 || bottom > chartHeight) continue
    const intersects = (y: number, other = y) => Math.min(y, other) < bottom + 10 && Math.max(y, other) > top - 10
    let left = 2
    for (let i = 0; i < plot.points.length; i++) {
      const point = plot.points[i]!
      const prev = plot.points[i - 1] ?? point
      const next = plot.points[i + 1] ?? plot.extension ?? point
      if (point.x - 10 >= left + labelWidth) break
      if (intersects(point.y)) left = next.x + 10
      else if (intersects(point.y, prev.y)) left = point.x + 10
    }
    if (left + labelWidth <= width - 2) return { top, left }
  }
  return null
}

export function nearest(points: { x: number }[], x: number) {
  let first = 0
  let last = points.length - 1
  while (first < last) {
    const mid = Math.floor((first + last) / 2)
    if (points[mid]!.x < x) first = mid + 1
    else last = mid
  }
  if (first > 0 && x - points[first - 1]!.x < points[first]!.x - x) return first - 1
  return first
}

export function move(key: string, index: number, count: number) {
  switch (key) {
    case 'Home': return 0
    case 'End': return count - 1
    case 'ArrowDown':
    case 'ArrowLeft': return Math.max(0, index - 1)
    case 'ArrowUp':
    case 'ArrowRight': return Math.min(count - 1, index + 1)
    default: return null
  }
}
