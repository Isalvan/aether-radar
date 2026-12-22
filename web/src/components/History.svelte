<script lang="ts">
  import { onMount } from 'svelte'
  import ChevronDown from '@lucide/svelte/icons/chevron-down'
  import Table2 from '@lucide/svelte/icons/table-2'
  import { chart, chartHeight, goalPosition, move, nearest } from '../lib/chart.ts'
  import { money } from '../lib/money.ts'
  import { date, sourceLabel } from '../lib/products.ts'
  import type { Assessment, Reading } from '../lib/types.ts'

  let { readings, assessment, done }: { readings: Reading[], assessment: Assessment, done: boolean } = $props()
  const uid = $props.id()
  let width = $state(400)
  let selected = $state<number | null>(null)
  let now = $state(Date.now())
  let labelWidth = $state(0)
  let labelHeight = $state(0)
  let plot = $derived(chart(readings, width, done ? { goalPriceMinor: null } : assessment, done ? null : now))
  let label = $derived(goalPosition(plot, width, labelWidth, labelHeight))
  let index = $derived(Math.min(selected ?? readings.length - 1, readings.length - 1))
  let point = $derived(plot.points[index])
  let reading = $derived(readings[index])
  // Con todas las marcas la gráfica se llena de líneas: basta con una de cada dos.
  let levels = $derived(plot.ticks.filter((_, i) => i % 2 === 0))
  let description = $derived(reading ? date(reading.observedAt, 'time') + ', ' + money(reading.priceMinor) + ', ' + sourceLabel[reading.source] : '')

  onMount(() => {
    if (done) return
    const clock = window.setInterval(() => now = Date.now(), 60000)
    return () => clearInterval(clock)
  })

  function pointer(e: PointerEvent & {currentTarget: HTMLDivElement}) {
    const element = e.currentTarget
    if (e.type === 'pointerdown') {
      element.focus({ preventScroll: true })
      element.setPointerCapture(e.pointerId)
    }
    const rect = element.getBoundingClientRect()
    selected = nearest(plot.points, (e.clientX - rect.left) * width / rect.width)
  }

  function keyboard(e: KeyboardEvent) {
    const next = move(e.key, index, readings.length)
    if (next !== null) {
      selected = next
      e.preventDefault()
    }
  }
</script>

<div class="row heading">
  <h2>Historial de precios</h2>
  {#if readings.length > 1}
    <p class="readout">
      {#if selected !== null && reading}
        <strong class="price">{money(reading.priceMinor)}</strong> · {date(reading.observedAt, 'short')}
      {:else}
        Toca la gráfica para ver cada precio
      {/if}
    </p>
  {/if}
</div>
{#if readings.length > 1 && point}
  <figure>
    <div class="axes" style:--space={!label && plot.target !== null ? labelHeight + 10 + 'px' : '0px'}>
      <div class="levels price" aria-hidden="true">
        {#each levels as tick}
          <span style:top={tick.y + 'px'}>{money(tick.value)}</span>
        {/each}
      </div>
      <div class="plot" bind:clientWidth={width} role="slider" tabindex="0"
        aria-label="Historial de precios" aria-valuetext={description}
        aria-valuemin="1" aria-valuemax={readings.length} aria-valuenow={index + 1}
        aria-describedby={uid + 'help'} onkeydown={keyboard} onpointerdown={pointer} onpointermove={pointer}>
        <svg viewBox={'0 0 ' + width + ' ' + chartHeight} height={chartHeight} preserveAspectRatio="none" aria-hidden="true">
          {#each levels as tick}
            <path d={'M0 ' + tick.y + 'H' + width} stroke="var(--line)"/>
          {/each}
          <path class="trace" pathLength="1" d={plot.path} fill="none" stroke="var(--blue)" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
          {#if plot.extension && plot.last}
            <path class="after" d={'M' + plot.last.x + ' ' + plot.last.y + 'H' + plot.extension.x} stroke="var(--blue)" stroke-width="3.5" stroke-linecap="round" opacity=".45"/>
          {/if}
          {#if plot.target !== null}
            <path d={'M0 ' + plot.target + 'H' + width} stroke="var(--rust)" stroke-width="2" stroke-dasharray="8 6"/>
          {/if}
          {#if selected !== null}
            <path d={'M' + point.x + ' 0V' + chartHeight} stroke="var(--muted)"/>
          {/if}
          <circle class="after" cx={point.x} cy={point.y} r="7" fill="var(--blue)" stroke="var(--paper)" stroke-width="3"/>
        </svg>
        {#if plot.target !== null}
          <span
            class={['goal', { outside: !label }]}
            style:top={label ? label.top + 'px' : undefined}
            style:left={label ? label.left + 'px' : undefined}
            style:--target={plot.target + 'px'}
            bind:offsetWidth={labelWidth}
            bind:offsetHeight={labelHeight}
          >Compra por debajo de <strong>{money(assessment.goalPriceMinor)}</strong></span>
        {/if}
      </div>
      <div class="scale">
        {date(readings[0]!.observedAt, 'short')}
        {#if !done}
          <span>Hoy</span>
        {:else}
          <span>{date(readings.at(-1)!.observedAt, 'short')}</span>
        {/if}
      </div>
    </div>
    <figcaption class="hidden" id={uid + 'help'}>Usa las flechas para recorrer las lecturas.</figcaption>
  </figure>
{:else if reading}
  <p class="muted">La primera lectura es del {date(reading.observedAt, 'short')}: {money(reading.priceMinor)}.{done ? '' : ' La gráfica empezará con la segunda.'}</p>
{:else}
  <p class="muted">Todavía no hay lecturas. El historial empezará con el primer precio.</p>
{/if}

{#if readings.length > 1 && assessment.lowestMinor !== null && assessment.medianMinor !== null}
  <p class="summary">
    {#if assessment.lowestMinor === assessment.medianMinor}
      En 90 días no ha bajado de <strong>{money(assessment.lowestMinor)}</strong>, su precio habitual.
    {:else}
      En 90 días, el mínimo es <strong>{money(assessment.lowestMinor)}</strong> y lo habitual, <strong>{money(assessment.medianMinor)}</strong>.
    {/if}
  </p>
{/if}

{#if readings.length > 1}
  <details>
    <summary><Table2 />Todos los precios<ChevronDown /></summary>
    <div class="records" role="region" aria-label="Lecturas de precio">
      <table>
        <thead><tr><th>Fecha</th><th>Origen</th><th>Precio</th></tr></thead>
        <tbody>
          {#each readings as row}
            <tr>
              <td>{date(row.observedAt, 'time')}</td>
              <td>{sourceLabel[row.source]}</td>
              <td class="price">{money(row.priceMinor)}</td>
            </tr>
          {/each}
        </tbody>
      </table>
    </div>
  </details>
{/if}

<style>
  .heading { margin-bottom: 20px; }
  h2 { font-size: clamp(1.55rem, 3vw, 2.15rem); }
  .readout { color: var(--muted); line-height: 1.75rem; }
  .readout strong { color: var(--blue); font-size: 1.15rem; }
  .scale { display: flex; justify-content: space-between; gap: 12px; color: var(--muted); font-size: .9rem; }
  .axes { display: grid; grid-template-columns: minmax(0, max-content) minmax(0, 1fr); column-gap: 10px; padding-top: var(--space); }
  .levels { display: grid; align-items: start; font-size: .84rem; color: var(--muted); line-height: 1.15; }
  .levels span { grid-area: 1 / 1; position: relative; transform: translateY(-50%); text-align: right; }
  .plot { position: relative; cursor: crosshair; touch-action: pan-y; }
  .plot svg { width: 100%; display: block; }
  .trace { animation: trace .75s ease-in-out; }
  .after { animation: appear .2s .7s backwards; }
  circle { transition: cx .12s ease-out, cy .12s ease-out; }
  @keyframes trace { from { stroke-dasharray: 1; stroke-dashoffset: 1; } to { stroke-dasharray: 1; stroke-dashoffset: 0; } }
  @keyframes appear { from { opacity: 0; } }
  .goal {
    position: absolute; width: max-content; max-width: calc(100% - 4px);
    pointer-events: none; text-wrap: balance; text-align: center;
    font-weight: 650; color: var(--rust); background: var(--paper); line-height: 1.3;
    font-size: .875rem; padding: 1px 3px;
  }
  .goal strong { white-space: nowrap; }
  .outside { right: 0; bottom: calc(100% + 6px); }
  .outside::after {
    content: ''; position: absolute; top: 100%; right: 0; width: 100%; height: calc(var(--target) + 6px);
    border-right: 2px dashed; border-top: 2px dashed;
  }
  .scale { grid-column: 2; margin-top: 4px; }
  .summary { margin-top: 20px; }
  details { margin-top: 12px; }
  summary { display: flex; min-height: 44px; align-items: center; gap: 8px; color: var(--blue); font-weight: 680; }
  summary { list-style: none; }
  summary::-webkit-details-marker { display: none; }
  summary > :global(svg:last-child) { transition: transform .22s; }
  details[open] summary > :global(svg:last-child) { transform: rotate(180deg); }
  .records { margin-block: 10px; }
  table { width: 100%; table-layout: fixed; border-collapse: collapse; text-align: left; font-size: .91rem; }
  th { position: sticky; top: 0; background: var(--paper); }
  th, td { padding: 10px 0; border-bottom: 1px solid var(--line); }
  th:first-child { width: 42%; }
  td:first-child { padding-right: 8px; }
  td:last-child, th:last-child { text-align: right; }
  @media (max-width: 740px) {
    .readout { width: 100%; }
    .goal, .levels { font-size: .81rem; }
    .axes { column-gap: 6px; }
  }
</style>
