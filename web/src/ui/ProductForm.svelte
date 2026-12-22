<script lang="ts">
  import { api } from '../lib/api.ts';
  import { moneyInput, parseMoney } from '../lib/format.ts';
  import type { Product, Wallet } from '../lib/types.ts';

  let { wallets, demo, product = null, onsaved }: { wallets: Wallet[]; demo: boolean; product?: Product | null; onsaved: (product: Product) => void } = $props();

  // svelte-ignore state_referenced_locally
  const initial = product;
  // svelte-ignore state_referenced_locally
  let mode = $state<'url' | 'manual'>(demo ? 'manual' : 'url');
  let url = $state('');
  let name = $state(initial?.name ?? '');
  let price = $state('');
  let target = $state(moneyInput(initial?.targetPriceMinor ?? null));
  let walletId = $state(initial?.walletId ?? '');
  let reserve = $state(moneyInput(initial?.reserveMinor ?? null));
  let error = $state('');
  let busy = $state(false);

  async function submit(event: SubmitEvent) {
    event.preventDefault();
    error = '';
    const targetPriceMinor = target.trim() ? parseMoney(target) : null;
    const reserveMinor = reserve.trim() && walletId ? parseMoney(reserve) : 0;
    const priceMinor = price.trim() ? parseMoney(price) : null;
    if ((target.trim() && targetPriceMinor === null) || reserveMinor === null || (!initial && mode === 'manual' && priceMinor === null)) {
      error = 'Escribe los importes así: 49,95';
      return;
    }
    busy = true;
    const common = { targetPriceMinor, walletId: walletId || null, reserveMinor };
    try {
      if (initial) onsaved(await api.update(initial.id, { name, ...common }));
      else if (mode === 'url') onsaved(await api.track({ url: url.trim(), ...common }));
      else onsaved(await api.track({ name, priceMinor: priceMinor!, ...common }));
    } catch (e) {
      error = (e as Error).message;
    } finally {
      busy = false;
    }
  }
</script>

<form onsubmit={submit}>
  {#if !initial && !demo}
    <div class="modes" role="group" aria-label="Cómo vigilarlo">
      <button type="button" aria-pressed={mode === 'url'} onclick={() => (mode = 'url')}>Con un enlace</button>
      <button type="button" aria-pressed={mode === 'manual'} onclick={() => (mode = 'manual')}>A mano</button>
    </div>
  {/if}

  {#if !initial && mode === 'url'}
    <label class="field">
      <span>Enlace del producto</span>
      <input type="url" bind:value={url} required placeholder="https://" />
      <span class="hint">Miro el precio una vez al día. Si la tienda no se deja leer, te lo digo y lo apuntas tú.</span>
    </label>
  {:else}
    <label class="field"><span>Qué quieres comprar</span><input bind:value={name} required maxlength="200" /></label>
    {#if !initial}
      <label class="field"><span>Precio de ahora (€)</span><input bind:value={price} required inputmode="decimal" placeholder="49,95" /></label>
      {#if demo}<p class="hint">En la demo no leo tiendas. Con tu cuenta basta con pegar el enlace.</p>{/if}
    {/if}
  {/if}

  <label class="field">
    <span>Precio al que lo comprarías (€)</span>
    <input bind:value={target} inputmode="decimal" placeholder="Decide el radar" />
    <span class="hint">Si lo dejas vacío, decido yo cuando tenga 14 días de historial.</span>
  </label>

  {#if wallets.length || walletId}
    <label class="field">
      <span>Hucha de Flowt</span>
      <select bind:value={walletId}>
        <option value="">Ninguna, mira solo el precio</option>
        {#if walletId && !wallets.some((w) => w.id === walletId)}<option value={walletId}>La hucha actual (no disponible)</option>{/if}
        {#each wallets as wallet (wallet.id)}<option value={wallet.id}>{wallet.name}</option>{/each}
      </select>
    </label>
    {#if walletId}
      <label class="field"><span>Dejar en la hucha (€)</span><input bind:value={reserve} inputmode="decimal" placeholder="0" /></label>
    {/if}
  {/if}

  {#if error}<p class="error" role="alert">{error}</p>{/if}
  <button class="btn primary" disabled={busy}>{initial ? 'Guardar' : 'Vigilar'}</button>
</form>

<style>
  form { display: grid; gap: 16px; }
  .modes { display: grid; grid-template-columns: 1fr 1fr; border: 1px solid var(--line-2); border-radius: 8px; overflow: hidden; }
  .modes button { border: 0; background: transparent; min-height: 42px; font-weight: 600; }
  .modes button[aria-pressed='true'] { background: var(--ink); color: var(--sheet); }
  .modes button:focus-visible { outline-offset: -4px; }
</style>
