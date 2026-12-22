import { flushSync } from 'svelte'
import { prefersReducedMotion } from 'svelte/motion'

const key = 'aether-radar.theme'
const colors = { light: '#fbf8ee', dark: '#121726' }

const gap = 1.12 // De cada lente al puente, en radios.

// Todos los fotogramas llevan los mismos trazos para poder interpolarse.
function lenses(x: number, y: number, r: number, spread = gap) {
  const lens = (cx: number) => `M${cx - r} ${y}a${r} ${r} 0 1 0 ${2 * r} 0a${r} ${r} 0 1 0 ${-2 * r} 0Z`
  return { clipPath: `path("${lens(x - r * spread)}${lens(x + r * spread)}")` }
}

// La montura se dibuja con lentes de radio 100 y sigue al recorte.
function frame(x: number, y: number, r: number) {
  return { transform: `translate(${x}px, ${y}px) scale(${r / 100}) translate(-250px, -130px)` }
}

function rims() {
  const box = document.createElement('div')
  box.className = 'rims'
  box.setAttribute('aria-hidden', 'true')
  box.innerHTML = `<svg width="500" height="260" viewBox="-250 -130 500 260" fill="none" stroke-linecap="round">
    <path d="M-34-58Q0-92 34-58" stroke="#171f33" stroke-width="34"/><path d="M-34-58Q0-92 34-58" stroke="#2c51df" stroke-width="20"/>
    <g stroke="#171f33" stroke-width="26"><circle cx="-112" r="109"/><circle cx="112" r="109"/></g>
    <g stroke="#ff7849" stroke-width="13"><circle cx="-112" r="109"/><circle cx="112" r="109"/></g>
    <g stroke="#ffc496" stroke-width="4"><path d="M-205-57A109 109 0 0 1-140-105"/><path d="M19-57A109 109 0 0 1 84-105"/></g>
  </svg>`
  return box
}

class Theme {
  private system = matchMedia('(prefers-color-scheme: dark)')
  dark = $state(false)

  constructor() {
    this.dark = this.chosen ? this.chosen === 'dark' : this.system.matches
    this.system.addEventListener('change', () => {
      if (!this.chosen) this.dark = this.system.matches
    })
    this.paintBar()
  }

  private get chosen() {
    return document.documentElement.dataset.theme
  }

  private set(dark: boolean) {
    this.dark = dark
    const root = document.documentElement
    // Si coincide con el sistema se olvida la elección y se le vuelve a seguir.
    if (dark === this.system.matches) delete root.dataset.theme
    else root.dataset.theme = dark ? 'dark' : 'light'
    try {
      if (this.chosen) localStorage.setItem(key, this.chosen)
      else localStorage.removeItem(key)
    } catch { /* Durará lo que dure la página. */ }
    this.paintBar()
  }

  private paintBar() {
    for (const scheme of ['light', 'dark'] as const) {
      const bar = document.querySelector<HTMLMetaElement>(`meta[name="theme-color"][media*="${scheme}"]`)
      if (bar) bar.content = colors[(this.chosen as 'light' | 'dark' | undefined) ?? scheme]
    }
  }

  // El tema nuevo se ve primero por los prismáticos: asoman, buscan y se abren.
  async toggle(from: Element) {
    const next = !this.dark
    if (prefersReducedMotion.current || !document.startViewTransition) return this.set(next)
    const root = document.documentElement
    const box = from.getBoundingClientRect()
    const glasses = rims()
    root.classList.add('looking')
    const transition = document.startViewTransition(() => {
      flushSync(() => this.set(next))
      document.body.append(glasses)
    })
    try {
      await transition.ready
      const w = innerWidth, h = innerHeight, r = Math.min(w, h) * .18
      const side = r * 1.85
      const path: [number, number, number, number, string][] = [
        [0, box.x + box.width / 2, box.y + box.height / 2, 1, 'cubic-bezier(.2, .9, .3, 1)'],
        [.2, Math.min(Math.max(box.x + box.width / 2, side), w - side), Math.max(box.y + box.height / 2, r), r * .8, 'ease-in-out'],
        [.44, w * .47, h * .4, r, 'ease-in-out'],
        [.64, w * .53, h * .56, r * 1.08, 'cubic-bezier(.7, 0, .8, .5)'],
      ]
      const duration = 1300, last = path.at(-1)!, end = Math.hypot(w, h)
      root.animate([
        ...path.map(([offset, x, y, size, easing]) => ({ ...lenses(x, y, size), offset, easing })),
        lenses(w / 2, h / 2, end, 0),
      ], { duration, pseudoElement: '::view-transition-new(root)', fill: 'both' })
      root.animate([
        ...path.map(([offset, x, y, size, easing]) => ({ ...frame(x, y, size), offset, easing, opacity: 1 })),
        { ...frame(last[1], last[2], last[3] * 1.5), offset: .8, opacity: 0 },
        { ...frame(last[1], last[2], last[3] * 1.5), opacity: 0 },
      ], { duration, pseudoElement: '::view-transition-group(rims)', fill: 'both' })
      await transition.finished
    } catch { /* Otra transición la ha interrumpido; el tema ya está puesto. */
    } finally {
      glasses.remove()
      if (!document.querySelector('.rims')) root.classList.remove('looking')
    }
  }
}

export const theme = new Theme()
