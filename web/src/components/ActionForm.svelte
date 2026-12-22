<script lang="ts">
  import { untrack } from 'svelte'
  import { message } from '../lib/api.ts'
  import { amount, asInput, euroText } from '../lib/money.ts'
  import type { Radar } from '../lib/radar.svelte.ts'
  import type { Product } from '../lib/types.ts'
  import Dialog from './Dialog.svelte'

  let { radar, product, action, close, removed }: {
    radar: Radar
    product: Product
    action: 'buy' | 'prices' | 'discard' | 'delete'
    close: () => void
    removed: () => void
  } = $props()

  const titles = { buy: 'Marcar como comprado', prices: 'Apuntar un precio', discard: '¿Descartar producto?', delete: '¿Borrar producto?' }
  const buttons = { buy: 'Marcar como comprado', prices: 'Guardar precio', discard: 'Descartar', delete: 'Borrar definitivamente' }
  const results = { buy: 'Compra apuntada.', prices: 'Precio apuntado.', discard: 'Descartado. Ese dinero se queda contigo.', delete: 'Producto borrado.' }
  let price = $state(untrack(() => action === 'buy' ? asInput(product.currentPriceMinor) : ''))
  let pending = $state(false)
  let error = $state('')

  async function submit(event: SubmitEvent) {
    event.preventDefault()
    if (pending) return
    error = ''
    pending = true
    try {
      if (action === 'delete') {
        await radar.client.remove(product.id)
        removed()
      } else {
        const value = action === 'discard' ? undefined : amount(price, 'El precio')
        const result = await radar.client.action(product.id, action, value)
        radar.update(result)
        void radar.loadAlerts()
      }
      radar.say(results[action])
      close()
    } catch (e) {
      error = message(e)
    } finally { pending = false }
  }
</script>

<Dialog title={titles[action]} {close} busy={pending}>
  <form onsubmit={submit} novalidate>
    <p><strong>{euroText(product.name)}</strong></p>
    {#if action === 'buy' || action === 'prices'}
      <label>{action === 'buy' ? '¿Cuánto pagaste? (€)' : 'Nuevo precio (€)'}
        <input bind:value={price} inputmode="decimal" required disabled={pending} placeholder="49,95" />
      </label>
      {#if action === 'buy'}
        <p class="hint">El radar no registra el gasto en Flowt. Allí entra por el correo del banco.</p>
      {/if}
    {:else if action === 'discard'}
      <p>Pasará a Cerrados. Puedes volver a vigilarlo cuando quieras.</p>
    {:else}
      <p>Se borrarán el producto y todo su historial de precios. No podrás recuperarlos.</p>
    {/if}
    {#if error}<p class="error" role="alert">{error}</p>{/if}
    <div class="actions">
      <button class={['button', {
        danger: action === 'delete',
        primary: action !== 'delete' && (action !== 'buy' || product.assessment.signal === 'buy'),
      }]} disabled={pending}>
        {pending ? 'Enviando…' : buttons[action]}
      </button>
      <button type="button" class="link" onclick={close} disabled={pending}>Cancelar</button>
    </div>
  </form>
</Dialog>
