<script lang="ts">
  import { money, signalLabel } from '../lib/format.ts';
  import { CORE, placeBlips, polar, RADIUS, SECTORS } from '../lib/plot.ts';
  import type { Product } from '../lib/types.ts';

  let { products, selected = null, onselect }: { products: Product[]; selected?: string | null; onselect?: (id: string) => void } = $props();

  const blips = $derived(placeBlips(products));
  const ready = $derived(products.filter((p) => p.assessment.signal === 'buy').length);
  const rings = [0.25, 0.5, 0.75].map((f) => CORE + f * (RADIUS - CORE));
  const ticks = Array.from({ length: 72 }, (_, i) => i * 5).map((angle) => ({ angle, a: polar(angle, RADIUS), b: polar(angle, RADIUS + (angle % 30 === 0 ? 9 : 5)) }));
  const borders = [60, 180, 300].map((angle) => ({ angle, a: polar(angle, CORE), b: polar(angle, RADIUS) }));

  let hovered = $state<string | null>(null);
  const active = $derived(blips.find((b) => b.product.id === (hovered ?? selected)) ?? null);

  const arc = (from: number, to: number, r: number, reverse = false) => {
    const a = polar(reverse ? to : from, r);
    const b = polar(reverse ? from : to, r);
    return `M${a.x} ${a.y}A${r} ${r} 0 0 ${reverse ? 0 : 1} ${b.x} ${b.y}`;
  };
  const short = (name: string) => (name.length > 22 ? `${name.slice(0, 21).trimEnd()}…` : name);
</script>

<figure>
  <svg viewBox="-236 -236 472 472" role="group" aria-label="Radar: cuanto más cerca del centro, antes puedes comprarlo">
    <defs>
      <path id="arc-price" d={arc(SECTORS.price.from, SECTORS.price.to, 218)} />
      <path id="arc-money" d={arc(SECTORS.money.from, SECTORS.money.to, 218)} />
      <path id="arc-both" d={arc(SECTORS.both.from, SECTORS.both.to, 227, true)} />
      <linearGradient id="beam" x1="0" y1="0" x2="1" y2="0">
        <stop offset="0" stop-color="var(--depth)" stop-opacity="0" />
        <stop offset="1" stop-color="var(--depth)" stop-opacity="0.22" />
      </linearGradient>
    </defs>

    <circle r={RADIUS} class="sheet" />
    <circle r={rings[1]} class="shoal" />
    {#each rings as r (r)}<circle {r} class="ring" />{/each}
    {#each borders as { angle, a, b } (angle)}
      <line x1={a.x} y1={a.y} x2={b.x} y2={b.y} class="ring" />
    {/each}
    <path class="beam" d="M0 0L{polar(-38, RADIUS).x} {polar(-38, RADIUS).y}A{RADIUS} {RADIUS} 0 0 1 0 {-RADIUS}Z" fill="url(#beam)" />
    <circle r={RADIUS} class="edge" />
    {#each ticks as { angle, a, b } (angle)}
      <line x1={a.x} y1={a.y} x2={b.x} y2={b.y} class="tick" />
    {/each}
    <circle r={CORE} class={['core', { lit: ready > 0 }]} />
    {#if ready === 0}<text class="core-label" y="4">Cómpralo</text>{/if}

    <text class="sector"><textPath href="#arc-price" startOffset="50%">Falta precio</textPath></text>
    <text class="sector"><textPath href="#arc-money" startOffset="50%">Falta dinero</textPath></text>
    <text class="sector"><textPath href="#arc-both" startOffset="50%">Faltan los dos</textPath></text>

    {#each blips as { product, x, y } (product.id)}
      <a
        href="#/p/{product.id}"
        class={['blip', product.assessment.signal, { on: active?.product.id === product.id }]}
        style:transform="translate({x}px, {y}px)"
        aria-label="{product.name}: {signalLabel[product.assessment.signal]}"
        onpointerenter={() => (hovered = product.id)}
        onpointerleave={() => (hovered = null)}
        onfocus={() => (hovered = product.id)}
        onblur={() => (hovered = null)}
        onclick={() => onselect?.(product.id)}
      >
        <circle r="18" class="hit" />
        <circle r={product.assessment.signal === 'buy' ? 9 : 7} class="dot" />
      </a>
    {/each}

    {#if active}
      <g class="tag" transform="translate({Math.max(-138, Math.min(138, active.x))} {active.y + (active.y > -120 ? -48 : 20)})">
        <rect x="-90" y="0" width="180" height="32" rx="6" />
        <text y="13.5" class="tag-name">{short(active.product.name)}</text>
        <text y="26">{active.product.currentPriceMinor === null ? 'Sin precio aún' : money(active.product.currentPriceMinor)}</text>
      </g>
    {/if}
  </svg>
</figure>

<style>
  svg { display: block; width: 100%; height: auto; overflow: visible; font-family: inherit; }
  .sheet { fill: var(--sheet); }
  .shoal { fill: var(--shoal); opacity: 0.55; }
  .ring { fill: none; stroke: var(--line); }
  .edge { fill: none; stroke: var(--ink); stroke-width: 1.5; }
  .tick { stroke: var(--ink-2); }
  .core { fill: var(--sheet); stroke: var(--beacon); stroke-width: 1.5; }
  .core.lit { fill: var(--beacon-wash); }
  text { text-anchor: middle; fill: var(--ink-2); font-size: 11.5px; }
  .core-label { fill: var(--beacon); font-weight: 650; }
  .sector { font-size: 12.5px; font-weight: 600; fill: var(--ink); }
  .beam { transform-origin: 0 0; animation: sweep 9s linear infinite; pointer-events: none; }
  @keyframes sweep { to { transform: rotate(360deg); } }
  .blip { transition: transform 0.7s cubic-bezier(0.2, 0.8, 0.2, 1); outline: none; }
  .hit { fill: transparent; }
  .dot { fill: var(--depth); stroke: var(--sheet); stroke-width: 2; }
  .buy .dot { fill: var(--beacon); }
  .learning .dot { fill: var(--sheet); stroke: var(--depth); }
  .blip.on .hit, .blip:focus-visible .hit { stroke: var(--ink); stroke-width: 1.5; }
  .tag { pointer-events: none; }
  .tag rect { fill: var(--ink); }
  .tag text { fill: var(--sheet); font-size: 11px; }
  .tag .tag-name { font-weight: 650; }
  @media (prefers-reduced-motion: reduce) {
    .beam { animation: none; }
    .blip { transition: none; }
  }
</style>
