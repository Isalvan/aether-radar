<script lang="ts">
  import { date, money } from '../lib/format.ts';
  import type { Reading } from '../lib/types.ts';

  let { readings, goal }: { readings: Reading[]; goal: number | null } = $props();

  let width = $state(560);
  const height = 244;
  const pad = { top: 42, right: 14, bottom: 26, left: 54 };
  const DAY = 86_400_000;

  const now = Date.now();
  const points = $derived(readings.map((r) => ({ ...r, t: Date.parse(r.observedAt) })));
  const start = $derived(Math.min(points[0]?.t ?? now, now - 7 * DAY));
  const prices = $derived([...points.map((p) => p.priceMinor), ...(goal ? [goal] : [])]);
  const step = $derived.by(() => {
    const raw = Math.max(100, Math.max(...prices) - Math.min(...prices) || Math.max(...prices) * 0.1) / 3;
    const unit = 10 ** Math.floor(Math.log10(raw));
    return [1, 2, 5, 10].map((m) => m * unit).find((s) => s >= raw) ?? raw;
  });
  const low = $derived(Math.max(0, Math.floor(Math.min(...prices) / step - 0.25) * step));
  const high = $derived(Math.ceil(Math.max(...prices) / step + 0.25) * step);
  const ticks = $derived(Array.from({ length: Math.round((high - low) / step) + 1 }, (_, i) => low + i * step));

  const x = $derived((t: number) => pad.left + ((t - start) / (now - start)) * (width - pad.left - pad.right));
  const y = $derived((v: number) => pad.top + ((high - v) / (high - low)) * (height - pad.top - pad.bottom));

  // En escalón: el precio vale hasta que se ve otro.
  const line = $derived(
    points.length ? `M${x(points[0]!.t)} ${y(points[0]!.priceMinor)}` + points.slice(1).map((p) => `H${x(p.t)}V${y(p.priceMinor)}`).join('') + `H${x(now)}` : '',
  );

  let cursor = $state<number | null>(null);
  const current = $derived(cursor === null ? null : (points[Math.min(cursor, points.length - 1)] ?? null));

  function move(event: PointerEvent) {
    const box = (event.currentTarget as SVGElement).getBoundingClientRect();
    const t = start + ((event.clientX - box.left - pad.left) / (width - pad.left - pad.right)) * (now - start);
    const found = points.findLastIndex((p) => p.t <= t);
    cursor = found < 0 ? 0 : found;
  }
  function key(event: KeyboardEvent) {
    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
    event.preventDefault();
    const last = points.length - 1;
    cursor = Math.max(0, Math.min(last, (cursor ?? last) + (event.key === 'ArrowLeft' ? -1 : 1)));
  }
</script>

{#if points.length}
  <div class="chart" bind:clientWidth={width}>
    <!-- svelte-ignore a11y_no_noninteractive_tabindex, a11y_no_noninteractive_element_interactions -->
    <svg {width} {height} role="img" aria-label="Historial de precios. Usa las flechas para recorrerlo." tabindex="0" onpointermove={move} onpointerdown={move} onpointerleave={() => (cursor = null)} onkeydown={key} onblur={() => (cursor = null)}>
      {#each ticks as tick (tick)}
        <line x1={pad.left} x2={width - pad.right} y1={y(tick)} y2={y(tick)} class="grid" />
        <text x={pad.left - 8} y={y(tick) + 4} text-anchor="end">{money(tick)}</text>
      {/each}
      <text x={pad.left} y={height - 6}>{date(start)}</text>
      <text x={width - pad.right} y={height - 6} text-anchor="end">hoy</text>
      {#if goal}
        <line x1={pad.left} x2={width - pad.right} y1={y(goal)} y2={y(goal)} class="goal" />
        <text x={pad.left + 6} y={y(goal) + 15} class="goal-label">Compra por debajo de {money(goal)}</text>
      {/if}
      <path d={line} class="line" />
      <circle cx={x(now)} cy={y(points.at(-1)!.priceMinor)} r="5" class="end" />
      {#if current}
        <line x1={x(current.t)} x2={x(current.t)} y1={pad.top} y2={height - pad.bottom} class="cross" />
        <circle cx={x(current.t)} cy={y(current.priceMinor)} r="5" class="end" />
      {/if}
    </svg>
    {#if current}
      <div class="tip" style:left="{Math.max(80, Math.min(width - 80, x(current.t)))}px">
        <strong class="num">{money(current.priceMinor)}</strong> desde el {date(current.t)}
        {#if current.claimedOriginalMinor}<br />La tienda dice «antes {money(current.claimedOriginalMinor)}»{/if}
      </div>
    {/if}
  </div>
  <details>
    <summary>Ver los precios en una tabla</summary>
    <table>
      <thead><tr><th>Fecha</th><th>Precio</th><th>«Antes»</th><th>Origen</th></tr></thead>
      <tbody>
        {#each [...points].reverse() as p, i (i)}
          <tr><td>{date(p.t)}</td><td class="num">{money(p.priceMinor)}</td><td class="num">{p.claimedOriginalMinor ? money(p.claimedOriginalMinor) : ''}</td><td>{{ shop: 'Tienda', manual: 'A mano', demo: 'Inventado' }[p.source]}</td></tr>
        {/each}
      </tbody>
    </table>
  </details>
{/if}

<style>
  .chart { position: relative; width: 100%; min-width: 0; }
  svg { display: block; touch-action: pan-y; border-radius: 6px; }
  text { font-size: 12px; fill: var(--ink-2); font-variant-numeric: tabular-nums; }
  .grid { stroke: var(--line); }
  .line { fill: none; stroke: var(--depth); stroke-width: 2; stroke-linejoin: round; }
  .goal { stroke: var(--beacon); stroke-width: 2; }
  .goal-label { fill: var(--ink); font-weight: 600; paint-order: stroke; stroke: var(--sheet); stroke-width: 4px; }
  .end { fill: var(--depth); stroke: var(--sheet); stroke-width: 2; }
  .cross { stroke: var(--line-2); }
  .tip { position: absolute; top: 0; translate: -50% 0; background: var(--ink); color: var(--sheet); padding: 7px 10px; border-radius: 6px; font-size: 0.82rem; pointer-events: none; width: max-content; max-width: 240px; }
  details { margin-top: 8px; font-size: 0.875rem; }
  summary { color: var(--ink-2); cursor: pointer; padding: 6px 0; }
  table { width: 100%; border-collapse: collapse; }
  th, td { text-align: left; padding: 6px 8px 6px 0; border-bottom: 1px solid var(--line); }
  th { font-weight: 600; }
</style>
