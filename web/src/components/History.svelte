<script lang="ts">
  import { onMount } from 'svelte'
  import ChevronLeft from '@lucide/svelte/icons/chevron-left'
  import ChevronRight from '@lucide/svelte/icons/chevron-right'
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
  let plot = $derived(chart(readings, width, assessment, done ? null : now))
  let label = $derived(goalPosition(plot, width, labelWidth, labelHeight))
  let index = $derived(Math.min(selected ?? readings.length - 1, readings.length - 1))
  let point = $derived(plot.points[index])
  let reading = $derived(readings[index])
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
  {#if reading}
    <div class="readout">
      <div>
        <strong class="display price">{money(reading.priceMinor)}</strong>
        <p>{date(reading.observedAt, 'time')} · {sourceLabel[reading.source]}</p>
      </div>
      <div class="step">
        <button aria-label="Lectura anterior" title="Lectura anterior" disabled={index === 0} onclick={() => selected = index - 1}><ChevronLeft /></button>
        <button aria-label="Lectura siguiente" title="Lectura siguiente" disabled={index === readings.length - 1} onclick={() => selected = index + 1}><ChevronRight /></button>
      </div>
    </div>
  {/if}
</div>
{#if reading && point}
  <figure>
    <div class="axes" style:--space={!label && plot.target !== null ? labelHeight + 10 + 'px' : '0px'}>
      <div class="levels price" aria-hidden="true">
        {#each plot.ticks as tick}
          <span style:top={tick.y + 'px'}>{money(tick.value)}</span>
        {/each}
      </div>
      <div class="plot" bind:clientWidth={width} role="slider" tabindex="0"
        aria-label="Historial de precios" aria-valuetext={description}
        aria-valuemin="1" aria-valuemax={readings.length} aria-valuenow={index + 1}
        aria-describedby={uid + 'help'} onkeydown={keyboard} onpointerdown={pointer} onpointermove={pointer}>
        <svg viewBox={'0 0 ' + width + ' ' + chartHeight} height={chartHeight} preserveAspectRatio="none" aria-hidden="true">
          <defs>
            <pattern id={uid + 'stripe'} width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(32)">
              <path d="M0 0V6" stroke="var(--blue)" stroke-width="2.5" opacity=".22"/>
            </pattern>
          </defs>
          {#each plot.ticks as tick}
            <path d={'M0 ' + tick.y + 'H' + width} stroke="var(--line)" stroke-dasharray="2 4"/>
          {/each}
          <path d={plot.fill} fill={'url(#' + uid + 'stripe)'}/>
          {#if plot.median !== null}
            <path d={'M0 ' + plot.median + 'H' + width} stroke="var(--muted)" stroke-width="2.5" stroke-dasharray="2 5"/>
          {/if}
          {#if plot.lowest !== null}
            <path d={'M0 ' + (plot.lowest - 8) + ' h14 l-7 9Z'} fill="var(--ink)" stroke="var(--paper)" stroke-width="1"/>
          {/if}
          <path d={plot.path} fill="none" stroke="var(--blue)" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
          {#if plot.extension && plot.last}
            <path d={'M' + plot.last.x + ' ' + plot.last.y + 'H' + plot.extension.x} stroke="var(--blue)" stroke-width="3" stroke-dasharray="7 5"/>
            <circle cx={plot.last.x} cy={plot.last.y} r="4.5" fill="var(--blue)"/>
          {/if}
          {#if plot.target !== null}
            <path d={'M0 ' + plot.target + 'H' + width} stroke="var(--rust)" stroke-width="2.5" stroke-dasharray="8 6"/>
          {/if}
          {#if plot.points.length < width / 8}
            {#each plot.points as pt}
              <circle cx={pt.x} cy={pt.y} r="3.5" fill="var(--blue)"/>
            {/each}
          {/if}
          <path d={'M' + point.x + ' 0V' + chartHeight} stroke="var(--ink)" stroke-width="1.5" stroke-dasharray="3 3"/>
          <circle cx={point.x} cy={point.y} r="8" fill="var(--blue)" stroke="var(--paper)" stroke-width="3"/>
          {#if plot.extension}
            <path transform={'translate(' + plot.extension.x + ' ' + plot.extension.y + ')'}
              d="M1 0H10M5 -5L10 0 5 5" fill="none" stroke="var(--blue)" stroke-width="2.5" stroke-linejoin="round"/>
          {/if}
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
      <div class={['scale', { single: done && readings.length === 1 }]}>
        {date(readings[0]!.observedAt, 'short')}
        {#if !done}
          <span>Hoy</span>
        {:else if readings.length > 1}
          <span>{date(readings.at(-1)!.observedAt, 'short')}</span>
        {/if}
      </div>
    </div>
    <figcaption class="hint" id={uid + 'help'}>
      {#if plot.extension}<span class="extension">Último precio hasta hoy, sin nuevas lecturas.</span>{/if}
      {#if readings.length === 1}De momento solo hay una lectura.
      {:else}Recorre la gráfica con el dedo, el ratón o las flechas.{/if}
    </figcaption>
  </figure>
{:else}
  <p class="muted">Todavía no hay lecturas. El historial empezará con el primer precio.</p>
{/if}

<dl>
  <div>
    <dt class="target">Objetivo</dt>
    <dd class="display price">{money(assessment.goalPriceMinor)}</dd>
  </div>
  <div><dt class="lowest">Mínimo</dt><dd class="display price">{money(assessment.lowestMinor)}</dd></div>
  <div><dt class="typical">Habitual</dt><dd class="display price">{money(assessment.medianMinor)}</dd></div>
</dl>
<p class="hint">Mínimo y precio habitual de los últimos 90 días.</p>

{#if readings.length}
  <details>
    <summary><Table2 />Ver tabla de precios</summary>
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
  .readout, .scale { display: flex; justify-content: space-between; gap: 12px; align-items: center; }
  .readout { text-align: right; gap: 20px; }
  .readout strong { font-size: 1.8rem; color: var(--blue); }
  .readout p, .scale { color: var(--muted); font-size: .9rem; }
  .step { display: flex; flex: none; gap: 4px; }
  button { width: 44px; display: grid; place-items: center; border-radius: 50%; border: 1px solid var(--edge); }
  button:hover:enabled { color: var(--blue); background: var(--tint); }
  button:disabled { opacity: .4; }
  .axes { display: grid; grid-template-columns: minmax(0, max-content) minmax(0, 1fr); column-gap: 10px; padding-top: var(--space); }
  .levels { display: grid; align-items: start; font-size: .84rem; color: var(--muted); line-height: 1.15; }
  .levels span { grid-area: 1 / 1; position: relative; transform: translateY(-50%); text-align: right; }
  .plot { position: relative; cursor: crosshair; touch-action: pan-y; }
  .plot svg { width: 100%; display: block; }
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
  .extension { display: inline-block; margin-right: 14px; }
  .extension::before { content: ''; display: inline-block; width: 24px; border-top: 3px dashed var(--blue); vertical-align: middle; margin-right: 8px; }
  .scale { grid-column: 2; margin-top: 4px; }
  .scale.single { justify-content: center; }
  figcaption { margin-top: 14px; }
  dl { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; padding-bottom: 10px; margin-top: 22px; }
  dt { color: var(--muted); font-size: .92rem; }
  .target { color: var(--rust); }
  dt::before { content: ''; display: inline-block; width: 18px; border-top: 2px dashed; vertical-align: middle; margin-right: 5px; }
  .typical::before { border-top-style: dotted; }
  .lowest::before { width: 0; border-top: 8px solid var(--ink); border-inline: 6px solid transparent; }
  dd { margin-top: 4px; font-size: clamp(1.1rem, 2.45vw, 1.7rem); }
  details { margin-top: 12px; }
  summary { display: flex; min-height: 44px; align-items: center; gap: 8px; color: var(--blue); font-weight: 680; }
  summary::after { content: '+'; }
  details[open] summary::after { content: '−'; }
  .records { margin-block: 10px; }
  table { width: 100%; table-layout: fixed; border-collapse: collapse; text-align: left; font-size: .91rem; }
  th { position: sticky; top: 0; background: var(--paper); }
  th, td { padding: 10px 0; border-bottom: 1px solid var(--line); }
  th:first-child { width: 42%; }
  td:first-child { padding-right: 8px; }
  td:last-child, th:last-child { text-align: right; }
  @media (max-width: 740px) {
    .readout { text-align: left; width: 100%; gap: 12px; }
    .goal, .levels { font-size: .81rem; }
    .axes { column-gap: 6px; }
  }
  @media (max-width: 380px) {
    dd { font-size: 1rem; }
    .target::before, .typical::before { width: 12px; }
    dt { font-size: .84rem; }
  }
</style>
