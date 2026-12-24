<script lang="ts">
  import Link2 from '@lucide/svelte/icons/link-horizontal'
  import PencilLine from '@lucide/svelte/icons/pencil-line'
  import { untrack } from 'svelte'
  import { message } from '../lib/api.ts'
  import { asInput, euroText, money } from '../lib/money.ts'
  import { changes, newProduct } from '../lib/products.ts'
  import type { Radar } from '../lib/radar.svelte.ts'
  import type { Product } from '../lib/types.ts'
  import Dialog from './Dialog.svelte'

  let { radar, product, shared = '', close, saved }: {
    radar: Radar
    product?: Product
    shared?: string
    close: () => void
    saved: (product: Product) => void
  } = $props()

  // Los datos de la tienda pueden cambiar mientras se edita la ficha.
  const original = untrack(() => product)
  let manual = $state(untrack(() => radar.me.demo || !!original))
  let link = $state(untrack(() => shared))
  let name = $state(original?.name ?? '')
  let price = $state('')
  let target = $state(asInput(original?.targetPriceMinor ?? null))
  let wallet = $state(original?.walletId ?? '')
  let reserve = $state(asInput(original?.reserveMinor || null))
  let idealo = $state(original?.idealoRef ?? '')
  let pending = $state(false)
  let error = $state('')
  let unavailable = $derived(original?.walletId && !radar.wallets.some(w => w.id === original.walletId))

  async function submit(event: SubmitEvent) {
    event.preventDefault()
    if (pending) return
    pending = true
    error = ''
    try {
      const fields = { name, target, wallet, reserve, ...(radar.idealo ? { idealo } : {}) }
      let result: Product
      if (original) {
        const patch = changes(original, fields)
        if (!Object.keys(patch).length) return close()
        result = await radar.client.edit(original.id, patch)
      } else {
        const data = newProduct(fields, manual ? { price } : { link })
        result = await radar.client.add(data)
        if ((result.url || result.idealoRef) && !result.lastError && result.currentPriceMinor === null) radar.poll(result)
      }
      radar.update(result)
      radar.say(original ? 'Cambios guardados.' : 'Añadido al radar.')
      saved(result)
    } catch (e) {
      error = message(e)
    } finally { pending = false }
  }
</script>

<Dialog title={original ? 'Editar producto' : 'Añadir producto'} {close} busy={pending}>
  <form onsubmit={submit} novalidate>
    {#if !original}
      {#if radar.me.demo}
        <p class="hint">En la demo solo puedes añadir a mano. Los precios son ficticios y el radar no visita tiendas reales.</p>
      {:else}
        <div class="modes" role="group" aria-label="Cómo añadir">
          <button type="button" aria-pressed={!manual} disabled={pending} onclick={() => { manual = false; error = '' }}><Link2 />Con enlace</button>
          <button type="button" aria-pressed={manual} disabled={pending} onclick={() => { manual = true; error = '' }}><PencilLine />A mano</button>
        </div>
      {/if}
    {/if}
    {#if manual}
      <label>Nombre
        <input bind:value={name} required disabled={pending} autocomplete="off" />
      </label>
      {#if !original}
        <label>Precio actual (€)
          <input bind:value={price} required={!idealo.trim()} disabled={pending} inputmode="decimal" placeholder="49,95" />
        </label>
      {/if}
    {:else}
      <label>Enlace de la tienda
        <input type="url" required bind:value={link} placeholder="https://" autocomplete="url" disabled={pending} />
        <small>Buscaremos el nombre y el precio al guardar.</small>
      </label>
    {/if}
    {#if radar.idealo}
      <label>Idealo o código de barras
        <input bind:value={idealo} disabled={pending} autocomplete="off" placeholder="Opcional" />
        <small>Para tiendas que no dejan leer el precio: pega el enlace del producto en idealo.es o su código de barras. Solo cuentan Amazon, MediaMarkt, PcComponentes y Fnac.</small>
      </label>
    {/if}
    <label>Precio objetivo (€)
      <input bind:value={target} disabled={pending} inputmode="decimal" placeholder="Opcional" />
      <small>Si lo dejas en blanco, el radar lo calculará con el historial.</small>
    </label>
    {#if radar.walletLoading}
      <p class="hint" role="status">Consultando las huchas…</p>
    {:else if radar.walletError}
      <div class="notice">{radar.walletError} <button type="button" class="link" disabled={pending} onclick={() => radar.loadWallets()}>Reintentar</button></div>
    {:else if !radar.me.flowtConnected}
      <p class="hint">{radar.connection ? 'Conecta Flowt en Ajustes para elegir una hucha.' : 'Flowt no está conectado. Puedes guardar sin hucha.'}</p>
    {:else if !radar.wallets.length}
      <p class="hint">No tienes huchas en Flowt. Puedes guardar sin hucha.</p>
    {/if}
    {#if radar.wallets.length || original?.walletId}
      <label>Hucha
        <select bind:value={wallet} disabled={pending}>
          <option value="">Sin hucha</option>
          {#if unavailable}
            <option value={original?.walletId}>{euroText(original?.assessment.walletName || 'Hucha actual')} (sin conexión)</option>
          {/if}
          {#each radar.wallets as w (w.id)}
            <option value={w.id}>{euroText(w.name)} · {money(w.balanceMinor)}</option>
          {/each}
        </select>
      </label>
      {#if wallet}
        <label>Cantidad a reservar (€)
          <input bind:value={reserve} disabled={pending} inputmode="decimal" placeholder="Opcional" />
          <small>Se resta del saldo disponible para esta compra. El dinero se queda en la hucha.</small>
        </label>
      {/if}
    {/if}
    {#if error}<p class="error" role="alert">{error}</p>{/if}
    <div class="actions">
      <button class="button primary" disabled={pending}>{pending ? 'Guardando…' : original ? 'Guardar cambios' : 'Añadir al radar'}</button>
      <button type="button" class="link" disabled={pending} onclick={close}>Cancelar</button>
    </div>
  </form>
</Dialog>

<style>
  .modes { display: grid; grid-template-columns: repeat(2, 1fr); background: var(--tint); border-radius: 12px; padding: 4px; }
  .modes button { border-radius: 9px; display: flex; align-items: center; justify-content: center; gap: 7px; font-size: .94rem; color: var(--blue); }
  [aria-pressed="true"] { background: var(--surface); box-shadow: 0 1px 5px #171f3322; }
  @media (max-width: 380px) { .modes button { font-size: .88rem; } }
</style>
