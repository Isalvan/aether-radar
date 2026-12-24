<script lang="ts">
  import ArchiveRestore from '@lucide/svelte/icons/archive-arrow-up'
  import ArrowLeft from '@lucide/svelte/icons/arrow-left'
  import ArrowUpRight from '@lucide/svelte/icons/arrow-up-right'
  import BadgePercent from '@lucide/svelte/icons/badge-percent'
  import CircleAlert from '@lucide/svelte/icons/circle-exclamation-point'
  import LoaderCircle from '@lucide/svelte/icons/loader-circle'
  import Pencil from '@lucide/svelte/icons/pencil'
  import Plus from '@lucide/svelte/icons/plus'
  import RefreshCw from '@lucide/svelte/icons/refresh-cw'
  import ShoppingBag from '@lucide/svelte/icons/shopping-bag'
  import Trash2 from '@lucide/svelte/icons/trash'
  import XCircle from '@lucide/svelte/icons/circle-x'
  import { message } from '../lib/api.ts'
  import { euroText, money } from '../lib/money.ts'
  import { ago, closed, date, priceOrigin, safeUrl, sourceLabel } from '../lib/products.ts'
  import type { Radar } from '../lib/radar.svelte.ts'
  import type { Product, Reading } from '../lib/types.ts'
  import ActionForm from './ActionForm.svelte'
  import ProductForm from './ProductForm.svelte'
  import Decision from './Decision.svelte'
  import Pig from './Pig.svelte'
  import History from './History.svelte'

  let { radar, product, removed }: { radar: Radar, product: Product, removed: () => void } = $props()
  let modal = $state<'edit' | 'buy' | 'prices' | 'discard' | 'delete' | null>(null)
  let sending = $state<'check' | 'resume' | 'refresh' | null>(null)
  let busy = $derived(sending !== null)
  let error = $state('')
  let readings = $state.raw<Reading[]>([])
  let loading = $state(true)
  let retry = $state(0)
  let readingError = $state('')
  let a = $derived(product.assessment)
  let done = $derived(closed(product))
  let shop = $derived(safeUrl(product.url))
  let buyNow = $derived(a.signal === 'buy')
  let checking = $derived(radar.checking.includes(product.id))
  let latest = $derived(readings.at(-1))
  let walletName = $derived(a.walletName || radar.wallets.find(w => w.id === product.walletId)?.name)

  $effect(() => {
    const id = product.id
    void retry
    let stale = false
    loading = true
    readingError = ''
    radar.client.history(id).then(data => {
      if (!stale) readings = data
    }).catch(e => {
      if (!stale) readingError = message(e)
    }).finally(() => {
      if (!stale) loading = false
    })
    return () => { stale = true }
  })

  async function run(action: 'resume' | 'check' | 'refresh') {
    if (busy) return
    error = ''
    sending = action
    try {
      const result = action === 'refresh' ? await radar.client.product(product.id)
        : await radar.client.action(product.id, action)
      radar.update(result)
      if (action === 'check') radar.poll(result)
      else {
        delete radar.checkError[result.id]
        radar.say(action === 'resume' ? 'El radar vuelve a vigilar este producto.' : 'Ficha actualizada.')
      }
    } catch (e) {
      if (action === 'resume') error = message(e)
      else radar.checkError[product.id] = message(e)
    } finally { sending = null }
  }

  function close() { modal = null }
</script>

<div class="row tools">
  <a class="link" href={done ? '#cerrados' : '#radar'}><ArrowLeft />{done ? 'Cerrados' : 'Mi radar'}</a>
  {#if !done}
    <button class="link" onclick={() => modal = 'edit'} disabled={busy}><Pencil />Editar</button>
  {/if}
</div>

<article>
  <header class="row">
    <h1 class={{ lengthy: product.name.length > 72 }}>{euroText(product.name)}</h1>
    {#if shop}
      <a class="link" href={shop} rel="noreferrer noopener" target="_blank">
        Ver en {euroText(product.store || 'la tienda')} <ArrowUpRight />
      </a>
    {/if}
  </header>

  <Decision {product} />
  {#if a.doubtfulDiscount && !done}
    <div class="notice discount">
      <strong><BadgePercent />Rebaja dudosa</strong>
      <p>La tienda anuncia que antes costaba {money(a.claimedOriginalMinor)}, pero en los 30 días anteriores a la rebaja llegó a estar a {money(a.referenceMinor)}.</p>
    </div>
  {/if}

  <div class="actions">
    {#if done}
      <button class="button" disabled={busy} onclick={() => run('resume')}><ArchiveRestore />{sending === 'resume' ? 'Guardando…' : 'Volver a vigilar'}</button>
    {:else}
      {#snippet purchase()}
        <button class={['button', { primary: buyNow }]} disabled={busy} onclick={() => modal = 'buy'}><ShoppingBag />Ya comprado</button>
      {/snippet}
      {#if buyNow}{@render purchase()}{/if}
      <button class={['button', { primary: !buyNow }]} disabled={busy} onclick={() => modal = 'prices'}><Plus />Apuntar precio</button>
      {#if !buyNow}{@render purchase()}{/if}
    {/if}
  </div>
  {#if error}<p class="error" role="alert">{error}</p>{/if}
  <div class="body">
    <section class="history">
      {#if readingError || (loading && !readings.length)}<h2>Historial de precios</h2>{/if}
      {#if readingError}
        <div class="row"><p class="error" role="alert">{readingError}</p><button class="link" onclick={() => retry++}>Reintentar</button></div>
      {:else if loading && !readings.length}
        <p class="drawing" role="status">Cargando precios…</p>
      {:else}
        <History {readings} assessment={a} {done} />
      {/if}
    </section>

    <div class="notes">
      {#if !done}<section>
        <div class="picture"><Pig /></div>
        <h2>{euroText(walletName || 'Tu hucha')}</h2>
        {#if !product.walletId}
          <p class="muted">Este producto no tiene hucha.</p>
          {#if !radar.me.flowtConnected}
            <a class="link" href="#ajustes">Conectar Flowt</a>
          {:else}
            <button class="link" disabled={busy} onclick={() => modal = 'edit'}>Elegir hucha</button>
          {/if}
        {:else}
          <dl>
            <div><dt>Disponible</dt><dd class="display">{money(a.availableMinor)}</dd></div>
            {#if product.reserveMinor}<div><dt>Reservado aparte</dt><dd>{money(product.reserveMinor)}</dd></div>{/if}
            {#if a.missingMinor !== null && a.missingMinor > 0}
              <div><dt>Te faltan</dt><dd>{money(a.missingMinor)}</dd></div>
            {/if}
          </dl>
          {#if a.availableMinor === null || a.signal === 'money_unknown'}
            <p class="hint">No se ha podido confirmar el saldo en Flowt. Puedes seguir vigilando el precio.</p>
          {/if}
        {/if}
      </section>{/if}
      <section>
        <div class="picture">
          <svg viewBox="0 0 70 70" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" fill="none" aria-hidden="true">
            <g transform="rotate(8 35 35)">
              <path d="M12 32V14H39L50 25V55H12Z" fill="var(--surface)"/>
              <path d="M38 14V26H50M21 25H28M21 34H33M21 43H27" stroke="var(--blue)"/>
            </g>
            <circle cx="45" cy="45" r="17" fill="#ff9062" stroke="#171f33"/>
            <path d="M45 35V45L53 49" stroke="#171f33"/>
          </svg>
        </div>
        <h2>Última lectura</h2>
        <div aria-live="polite">
          {#if latest}
            <p title={date(latest.observedAt, 'time')}><span class="when">{ago(latest.observedAt)}</span> · {(latest.source === 'idealo' && priceOrigin(product)) || sourceLabel[latest.source]}</p>
          {:else if !loading && !readingError}
            <p class="muted">Aún no hay precios registrados.</p>
          {/if}
          {#if product.lastCheckedAt && latest?.observedAt !== product.lastCheckedAt}
            <p class="hint">{product.url ? 'Tienda' : 'idealo'} consultad{product.url ? 'a' : 'o'} {ago(product.lastCheckedAt)}.</p>
          {/if}
          {#if product.lastError}
            <p class="issue"><CircleAlert />{euroText(product.lastError)}</p>
            {#if product.currentPriceMinor !== null}<p class="hint">Se mantiene el último precio conocido.</p>{/if}
          {/if}
          {#if checking}
            <p class="checking"><LoaderCircle class="spin" />Leyendo la tienda…</p>
          {:else if radar.checkError[product.id]}
            <p class="issue">{radar.checkError[product.id]}</p>
            <button class="link" disabled={busy} onclick={() => run('refresh')}>{sending === 'refresh' ? 'Actualizando…' : 'Actualizar ficha'}</button>
          {/if}
        </div>
        {#if shop && !done && !radar.me.demo}
          <button class="link" disabled={busy || checking} onclick={() => run('check')}><RefreshCw />{sending === 'check' ? 'Pidiendo lectura…' : 'Leer tienda ahora'}</button>
          <p class="hint">Puedes pedir una lectura cada 5 minutos.</p>
        {/if}
      </section>
    </div>
  </div>
  <footer class="row">
    {#if !done}<button class="link discard" onclick={() => modal = 'discard'} disabled={busy}><XCircle />Descartar</button>{/if}
    <button class="link danger" onclick={() => modal = 'delete'} disabled={busy}><Trash2 />Borrar producto</button>
  </footer>
</article>

{#if modal === 'edit'}
  <ProductForm {radar} {product} {close} saved={close} />
{:else if modal}
  <ActionForm {radar} {product} action={modal} {close} {removed} />
{/if}

<style>
  .tools { margin: -20px 0 12px; }
  header { margin-bottom: 20px; }
  h1 { font-size: clamp(1.55rem, 2.8vw, 2.35rem); }
  h1.lengthy { font-size: clamp(1.18rem, 2vw, 1.65rem); line-height: 1.25; }
  .discount { margin-top: 16px; }
  .discount strong, .issue, .checking { display: flex; align-items: center; gap: 8px; }
  .discount p { margin-top: 4px; }
  .actions { margin: 22px 0 12px; }
  .discard { color: var(--muted); }
  .body { margin-top: clamp(30px, 3.8vw, 52px); }
  h2 { font-size: clamp(1.55rem, 2.45vw, 2rem); margin-bottom: 16px; }
  .drawing { min-height: 300px; color: var(--muted); }
  .when { display: inline-block; }
  .when::first-letter { text-transform: uppercase; }
  .notes {
    display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 24px clamp(30px, 6vw, 88px);
    border-top: 1px solid var(--line); margin-top: 24px; padding-top: 28px;
  }
  .notes section { display: grid; grid-template-columns: clamp(42px, 4vw, 56px) 1fr; align-content: start; column-gap: clamp(12px, 1.5vw, 24px); }
  .notes section > * { grid-column: 2; }
  .notes .picture { grid-area: 1 / 1 / span 2; margin-top: -6px; }
  .picture svg { display: block; width: 100%; }
  .notes h2 { font-size: clamp(1.25rem, 1.8vw, 1.45rem); margin-bottom: 6px; }
  .notes .hint { margin-top: 8px; }
  .notes .link { margin-top: 8px; justify-self: start; }
  .issue { align-items: flex-start; color: var(--rust); margin-top: 10px; }
  .checking { color: var(--blue); margin-block: 8px; }
  dl > div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 2px 12px; padding-block: 3px; align-items: baseline; }
  dt { color: var(--muted); }
  dd { text-align: right; font-weight: 680; font-variant-numeric: tabular-nums; }
  dd.display { font-size: 1.3rem; font-weight: 720; color: var(--blue); }
  footer { margin-top: 30px; }
  @media (max-width: 760px) {
    .tools { margin-bottom: 8px; }
    header { gap: 2px; margin-bottom: 16px; }
    .notes { grid-template-columns: 1fr; }
  }
  @media (max-width: 620px) {
    .actions { margin-top: 14px; gap: 10px; }
    /* Con letra grande pasan a dos filas en vez de partir palabras. */
    .actions .button { flex: 1 1 0; min-inline-size: max-content; padding-inline: .6em; white-space: nowrap; }
    .body { margin-top: 28px; }
  }
  @media (max-width: 379px) { .actions .button :global(svg) { display: none; } }
</style>
