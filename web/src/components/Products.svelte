<script lang="ts">
  import { onMount, untrack } from 'svelte'
  import { flip } from 'svelte/animate'
  import Archive from '@lucide/svelte/icons/archive'
  import ArrowRight from '@lucide/svelte/icons/arrow-right'
  import BadgeCheck from '@lucide/svelte/icons/badge-check'
  import ChevronRight from '@lucide/svelte/icons/chevron-right'
  import Plus from '@lucide/svelte/icons/plus'
  import RefreshCw from '@lucide/svelte/icons/refresh-cw'
  import ShoppingBag from '@lucide/svelte/icons/shopping-bag'
  import XCircle from '@lucide/svelte/icons/circle-x'
  import { euroText, money } from '../lib/money.ts'
  import { ms } from '../lib/motion.ts'
  import { date, groupProducts, matches } from '../lib/products.ts'
  import { detailLink } from '../lib/routes.ts'
  import type { Radar } from '../lib/radar.svelte.ts'
  import Lookout from './Lookout.svelte'
  import Warnings from './Warnings.svelte'
  import Signal from './Signal.svelte'

  let { radar, opened, archive, add }: { radar: Radar, opened: string, archive: boolean, add: () => void } = $props()
  let groups = $derived(groupProducts(radar.products))
  let all = $derived(archive ? groups.archive : groups.waiting)
  let search = $state('')
  // Con pocos productos se encuentran a simple vista.
  let searchable = $derived(all.length > 8)
  let rows = $derived(searchable && search.trim() ? all.filter(item => matches(item, search.trim())) : all)
  let entering = $state(untrack(() => !radar.shown))

  onMount(() => {
    radar.shown = true
    // Lo que llegue después no debe repetir la entrada.
    const timer = setTimeout(() => entering = false, 900)
    return () => clearTimeout(timer)
  })
</script>

{#if archive}
  <h1>Cerrados</h1>
  {#if all.length}
    <p class="savings">Te has ahorrado <strong class="display price">{money(groups.saved)}</strong> al descartar.</p>
    <p class="hint">Sumamos el último precio conocido de cada producto descartado.</p>
  {:else}
    <div class="empty">
      <Archive /><h2>Aún no has cerrado nada</h2>
      <p>Aquí verás lo que has comprado o descartado.</p><a class="link" href="#radar">Volver a mi radar <ArrowRight /></a>
    </div>
  {/if}
{:else if !groups.ready.length && !all.length}
  <div class="empty">
    <div class="first"><Lookout /></div>
    <h1>Estrena tu <em>radar</em></h1>
    <p>{radar.me.demo ? 'Apunta el nombre y el precio de algo que quieras comprar.' : 'Pega el enlace de algo que quieras comprar o apunta el precio a mano.'}</p>
    <button class="button primary" onclick={add}><Plus />Añadir producto</button>
  </div>
{:else}
  <div class="row heading">
    {#if groups.ready.length}
      <h1>Para comprar <em>hoy</em></h1>
    {:else}
      <h1>Hoy toca <em>esperar</em></h1>
    {/if}
    <button class="link refresh" aria-label="Actualizar" title="Actualizar" disabled={radar.loading}
      onclick={() => radar.refresh()}>
      <RefreshCw class={radar.loading ? 'spin' : ''} /><span>{radar.loading ? 'Actualizando…' : 'Actualizar'}</span>
    </button>
  </div>
  {#if groups.ready.length}
    <ul class={['tickets', { entering }]}>
      {#each groups.ready as item, i (item.id)}
        <li style:--i={i} animate:flip={{ duration: ms(260) }}>
          <a class="ticket" style:view-transition-name={item.id === opened ? 'vale' : null} href={detailLink(item.id)}>
            {#if i === 0}<div class="peeking"><Lookout peek /></div>{:else}<span class="seal"><BadgeCheck /></span>{/if}
            <div class="purchase">
              <h2>{euroText(item.name)}</h2>
              <p>{euroText(item.assessment.reason)}</p>
              <Warnings product={item} {radar} />
            </div>
            <div class="stub">
              <span class="amount"><span class="display price" style:--chars={money(item.currentPriceMinor).length}>{money(item.currentPriceMinor)}</span></span>
              <span class="go"><ArrowRight /></span>
            </div>
          </a>
        </li>
      {/each}
    </ul>
  {:else}
    <p class="muted note">Todavía no hay ningún producto listo para comprar.</p>
  {/if}
  {#if all.length}
    <h2 class="block">En espera <span>{all.length}</span></h2>
  {/if}
{/if}

{#if searchable}
  <input class="search" type="search" bind:value={search} placeholder="Buscar" aria-label="Buscar producto" />
  {#if !rows.length}<p class="muted note" role="status">No hay ningún producto que se llame así.</p>{/if}
{/if}
{#if rows.length}
  <ul class={["lines", { archive, entering }]}>
    {#each rows as item, i (item.id)}
      <li style:--i={Math.min(i + groups.ready.length, 9)} animate:flip={{ duration: ms(260) }}>
        <a class="line" style:view-transition-name={item.id === opened ? 'vale' : null} href={detailLink(item.id)}>
          <div class="summary">
            <h3>{euroText(item.name)}</h3>
            {#if archive}
              {#if item.closedAt}<p>{date(item.closedAt)}</p>{/if}
            {:else}
              <p>{euroText(item.assessment.reason)}</p>
              <Warnings product={item} {radar} />
            {/if}
          </div>
          <div class="signal">
            {#if archive}
              {#if item.status === 'bought'}<ShoppingBag />Comprado{:else}<XCircle />Descartado{/if}
            {:else}
              <Signal signal={item.assessment.signal} />
            {/if}
          </div>
          <div class="price display">
            {#if item.status === 'bought'}{@render linePrice(item.boughtPriceMinor)}
            {:else if item.currentPriceMinor !== null}{@render linePrice(item.currentPriceMinor)}
            {:else}<span>Sin precio</span>{/if}
          </div>
          <ChevronRight />
        </a>
      </li>
    {/each}
  </ul>
{/if}

{#snippet linePrice(value: number | null)}
  <span class="number" style:--chars={money(value).length}>{money(value)}</span>
{/snippet}

<style>
  ul { list-style: none; padding: 0; }
  .entering li { animation: arrive .38s calc(var(--i) * 45ms) cubic-bezier(.2, .8, .3, 1) backwards; }
  @keyframes arrive { from { opacity: 0; transform: translateY(14px); } }
  .entering .peeking :global(svg) { animation: peek .5s .35s cubic-bezier(.3, 1.4, .5, 1) backwards; }
  @keyframes peek { from { transform: translateY(75%); } }
  .search { margin-top: 18px; max-width: 420px; }
  .first { width: min(230px, 70%); }
  .heading { flex-wrap: nowrap; gap: 8px; }
  .refresh { flex: 0 0 auto; color: var(--muted); font-size: .95rem; min-width: 44px; }
  .note { margin-top: 16px; font-size: 1.1rem; }
  .tickets { display: grid; gap: 12px; margin-top: clamp(24px, 2.7vw, 36px); }
  .ticket {
    --warn-ink: #ffddaa;
    background: #2445ce; color: #fffaf0;
    display: grid;
    grid-template-columns: 17% minmax(0, 1fr) clamp(215px, 25vw, 320px);
    align-items: center;
    border-radius: 17px;
    isolation: isolate;
    position: relative;
  }
  .peeking { align-self: end; width: 110%; justify-self: center; overflow: hidden; border-radius: 0 0 0 24px; padding-top: 16px; margin-left: 18px; }
  .seal { display: grid; place-items: center; }
  .seal :global(svg) { width: 54px; height: 54px; }
  .purchase { padding: clamp(26px, 3vw, 40px) clamp(18px, 3vw, 42px); }
  .purchase h2 { font-size: clamp(1.7rem, 2.8vw, 2.3rem); }
  .purchase p { margin-top: 10px; font-size: 1.075rem; }
  .stub {
    display: flex; align-items: center; justify-content: space-between; gap: 8px;
    align-self: stretch; position: relative;
    border-left: 2px dashed #ffffff78;
    padding: 20px clamp(18px, 2.5vw, 36px);
    font-size: clamp(2.2rem, 3.8vw, 3.45rem);
  }
  .stub::before, .stub::after {
    content: ''; position: absolute; width: 24px; height: 24px;
    background: var(--paper); border-radius: 50%; left: -13px;
  }
  .stub::before { top: -12px; }
  .stub::after { bottom: -12px; }
  .amount { container-type: inline-size; flex: 1; display: flex; align-items: center; }
  .amount .price, .line .number { font-size: min(1em, calc(166cqi / var(--chars))); white-space: nowrap; }
  .go { flex: none; width: 44px; height: 44px; font-size: 1.3rem; background: #fffaf0; color: #2445ce; border-radius: 50%; display: grid; place-items: center; transition: transform .18s; }
  .ticket:active { transform: scale(.985); }
  /* En el móvil :hover se queda puesto después de tocar. */
  @media (hover: hover) {
    .ticket:hover { background: #183abf; }
    .ticket:hover .go { transform: translateX(4px); }
  }
  .block span { font-size: .65em; color: var(--muted); margin-left: 5px; font-weight: 530; }
  .savings { margin: 24px 0 10px; font-size: clamp(1.18rem, 2vw, 1.45rem); text-wrap: balance; }
  .savings strong { display: inline-block; max-width: 100%; position: relative; color: var(--blue); font-size: 1.42em; }
  .savings strong::after {
    content: ''; position: absolute; inset: 100% 0 auto; height: .28em;
    border-top: .14em solid var(--orange); border-radius: 50%; transform: rotate(-4deg);
  }
  .savings + .hint { text-wrap: balance; }
  .lines { border-top: 1.5px solid var(--ink); margin-top: 18px; }
  .lines.archive { margin-top: clamp(26px, 3vw, 38px); }
  .archive .signal { color: var(--muted); }
  .line {
    display: grid; grid-template-columns: 1fr 205px minmax(126px, 15%) 24px;
    gap: clamp(12px, 2vw, 30px); align-items: center;
    border-bottom: 1px solid var(--line); padding-block: 22px;
  }
  .line:is(:hover, :focus-visible) h3 { color: var(--blue); text-decoration: underline; text-decoration-thickness: 1.5px; text-underline-offset: .15em; }
  .summary h3, .purchase h2 { display: -webkit-box; -webkit-line-clamp: 2; line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; padding-bottom: .07em; }
  .summary p { margin-top: 4px; color: var(--muted); }
  .signal { display: flex; align-items: center; gap: 8px; font-size: .965rem; }
  .line .price { container-type: inline-size; font-size: clamp(1.46rem, 2.3vw, 1.9rem); text-align: right; line-height: 1.1; }
  .line .price span:not(.number) { color: var(--muted); font-size: .7em; }
  .line > :global(svg) { color: var(--muted); }
  @media (max-width: 900px) {
    .line { grid-template-columns: 1fr 165px 115px 20px; }
    .ticket { grid-template-columns: 16% 1fr 200px; }
    .purchase { padding-inline: 20px; }
    .stub { padding-inline: 18px; }
    .go { width: 36px; height: 36px; }
  }
  @media (max-width: 710px) {
    .heading h1 { font-size: clamp(1.65rem, 7.8vw, 2.9rem); }
    .refresh span { display: none; }
    .refresh { margin-right: -6px; }
    .ticket { grid-template-columns: minmax(0, 1fr); }
    .peeking { grid-area: 2 / 1; justify-self: end; margin: 0 64px 0 0; width: min(20vw, 114px); padding: 0; z-index: 1; }
    .seal { display: none; }
    .purchase { padding: 22px; }
    .purchase p { font-size: 1rem; }
    .stub { grid-area: 2 / 1; min-height: 82px; padding: 16px 20px; border-left: 0; border-top: 2px dashed #ffffff78; font-size: clamp(1.65rem, 8.7vw, 2.5rem); }
    li:first-child .amount { margin-right: calc(min(20vw, 114px) + 4px); }
    .stub::before, .stub::after { left: auto; top: -13px; }
    .stub::before { left: -12px; }
    .stub::after { right: -12px; }
    .line { display: flex; flex-wrap: wrap; gap: 7px 8px; padding-block: 18px; container-type: inline-size; }
    .summary { display: contents; }
    .summary h3 { flex: 1; }
    .line .price { container-type: normal; flex: none; font-size: 1.3rem; }
    .line .number { font-size: min(1em, calc(60cqi / var(--chars))); }
    .line > :global(svg) { width: 16px; }
    .summary p { order: 1; flex: 1 0 100%; margin: 0; font-size: .965rem; }
    .signal { order: 2; font-size: .91rem; margin-right: 8px; }
    .summary :global(.warnings) { order: 3; margin-top: 0; }
    .archive .line { display: grid; grid-template-columns: 1fr auto 16px; }
    .archive .signal { justify-self: end; margin-right: 0; }
  }
</style>
