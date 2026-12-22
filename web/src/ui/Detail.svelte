<script lang="ts">
  import { api } from '../lib/api.ts';
  import { ago, date, money, moneyInput, parseMoney, signalLabel } from '../lib/format.ts';
  import type { Product, Reading, Wallet } from '../lib/types.ts';
  import Dialog from './Dialog.svelte';
  import PriceChart from './PriceChart.svelte';
  import ProductForm from './ProductForm.svelte';

  let { product, wallets, demo, onchange, onremoved }: { product: Product; wallets: Wallet[]; demo: boolean; onchange: (p: Product) => void; onremoved: (id: string) => void } = $props();

  const a = $derived(product.assessment);
  const open = $derived(product.status === 'watching' || product.status === 'ready');
  let readings = $state<Reading[]>([]);
  let dialog = $state<'edit' | 'price' | 'buy' | 'remove' | null>(null);
  let amount = $state('');
  let error = $state('');
  let notice = $state('');
  let busy = $state(false);

  $effect(() => {
    void product.lastCheckedAt;
    void product.currentPriceMinor;
    const id = product.id;
    api.prices(id).then((r) => { if (id === product.id) readings = r; }, (e) => (error = (e as Error).message));
  });

  async function run(action: () => Promise<Product>, done = '') {
    busy = true;
    error = notice = '';
    try {
      onchange(await action());
      notice = done;
      dialog = null;
    } catch (e) {
      error = (e as Error).message;
    } finally {
      busy = false;
    }
  }

  function askAmount(kind: 'price' | 'buy') {
    amount = kind === 'buy' ? moneyInput(product.currentPriceMinor) : '';
    error = '';
    dialog = kind;
  }

  function saveAmount(event: SubmitEvent) {
    event.preventDefault();
    const minor = parseMoney(amount);
    if (minor === null) error = 'Escribe el importe así: 49,95';
    else void run(() => (dialog === 'buy' ? api.buy(product.id, minor) : api.addPrice(product.id, minor)));
  }

  async function remove() {
    busy = true;
    try {
      await api.remove(product.id);
      onremoved(product.id);
    } catch (e) {
      error = (e as Error).message;
      busy = false;
    }
  }
</script>

<article>
  <a class="back" href="#/">← Todo el radar</a>
  <header>
    <div>
      <h1>{product.name}</h1>
      {#if product.url}<a class="hint" href={product.url} target="_blank" rel="noreferrer">Ver en {product.store}</a>{/if}
    </div>
    {#if product.currentPriceMinor !== null}<p class="price num">{money(product.boughtPriceMinor ?? product.currentPriceMinor)}</p>{/if}
  </header>

  {#if open}
    <section class={['verdict', { buy: a.signal === 'buy' }]}>
      <h2>{signalLabel[a.signal]}</h2>
      <p>{a.reason}</p>
    </section>
  {:else}
    <section class="verdict">
      <h2>{product.status === 'bought' ? 'Comprado' : 'Descartado'}{product.closedAt ? ` el ${date(product.closedAt)}` : ''}</h2>
      <p>{product.status === 'bought' ? 'Ya es tuyo. El radar ha dejado de mirarlo.' : product.currentPriceMinor !== null ? `${money(product.currentPriceMinor)} que no te has gastado.` : 'Has decidido que no lo quieres.'}</p>
    </section>
  {/if}

  {#if open && a.doubtfulDiscount && a.claimedOriginalMinor && a.referenceMinor}
    <section class="doubt">
      <h3>La rebaja no cuadra</h3>
      <p>La tienda dice «antes {money(a.claimedOriginalMinor)}», pero en los 30 días anteriores a la rebaja lo vi a {money(a.referenceMinor)}.</p>
    </section>
  {/if}
  {#if open && product.lastError}<p class="error">{product.lastError}</p>{/if}
  {#if error && !dialog}<p class="error" role="alert">{error}</p>{/if}
  {#if notice}<p class="hint" role="status">{notice}</p>{/if}

  <div class="actions">
    {#if open}
      <button class={['btn', { buy: a.signal === 'buy' }]} disabled={busy} onclick={() => askAmount('buy')}>Lo he comprado</button>
      <button class="btn" disabled={busy} onclick={() => askAmount('price')}>Apuntar precio</button>
      {#if product.url}<button class="btn" disabled={busy} onclick={() => run(() => api.check(product.id), 'Mirando la tienda. Tarda unos segundos.')}>Mirar ahora</button>{/if}
      <button class="btn" disabled={busy} onclick={() => (dialog = 'edit')}>Editar</button>
      <button class="btn quiet" disabled={busy} onclick={() => run(() => api.discard(product.id))}>Ya no lo quiero</button>
    {:else}
      <button class="btn" disabled={busy} onclick={() => run(() => api.resume(product.id))}>Volver a vigilarlo</button>
      <button class="btn quiet" disabled={busy} onclick={() => (dialog = 'remove')}>Borrar</button>
    {/if}
  </div>

  {#if readings.length}
    <section>
      <h2 class="section">Historial de precios</h2>
      <PriceChart {readings} goal={open ? a.goalPriceMinor : null} />
    </section>
  {/if}

  <dl>
    {#if a.lowestMinor !== null}<div><dt>Mínimo en 90 días</dt><dd class="num">{money(a.lowestMinor)}</dd></div>{/if}
    {#if a.medianMinor !== null}<div><dt>Precio habitual</dt><dd class="num">{money(a.medianMinor)}</dd></div>{/if}
    {#if a.walletName && a.availableMinor !== null}<div><dt>Disponible en {a.walletName}</dt><dd class="num">{money(a.availableMinor)}</dd></div>{/if}
    {#if product.lastCheckedAt}<div><dt>Última lectura</dt><dd>{ago(product.lastCheckedAt)}</dd></div>{/if}
  </dl>
</article>

{#if dialog === 'edit'}
  <Dialog title="Editar" onclose={() => (dialog = null)}>
    <ProductForm {product} {wallets} {demo} onsaved={(p) => { dialog = null; onchange(p); }} />
  </Dialog>
{:else if dialog === 'price' || dialog === 'buy'}
  <Dialog title={dialog === 'buy' ? '¿Cuánto has pagado?' : '¿A cuánto está ahora?'} onclose={() => (dialog = null)}>
    <form onsubmit={saveAmount}>
      <label class="field"><span>Importe (€)</span><input bind:value={amount} inputmode="decimal" required /></label>
      {#if dialog === 'buy'}<p class="hint">Aquí solo se marca como comprado. El gasto entra en Flowt por el correo del banco.</p>{/if}
      {#if error}<p class="error" role="alert">{error}</p>{/if}
      <button class="btn primary" disabled={busy}>Guardar</button>
    </form>
  </Dialog>
{:else if dialog === 'remove'}
  <Dialog title="¿Borrar {product.name}?" onclose={() => (dialog = null)}>
    <p>Se borra también su historial de precios. No se puede deshacer.</p>
    {#if error}<p class="error" role="alert">{error}</p>{/if}
    <button class="btn primary" disabled={busy} onclick={remove}>Borrar</button>
  </Dialog>
{/if}

<style>
  article { display: grid; gap: 20px; min-width: 0; }
  article > * { min-width: 0; }
  .back { font-weight: 600; text-decoration: none; justify-self: start; padding: 6px 0; }
  .back:hover { text-decoration: underline; }
  header { display: flex; justify-content: space-between; align-items: start; gap: 20px; }
  header > div { min-width: 0; }
  h1 { font-size: clamp(1.5rem, 3vw, 2rem); overflow-wrap: anywhere; }
  .price { font-size: clamp(1.5rem, 3vw, 2rem); font-weight: 680; white-space: nowrap; line-height: 1.15; }
  .verdict { padding: 18px 20px; border-radius: 12px; background: var(--shoal); display: grid; gap: 4px; }
  .verdict h2 { font-size: 1.25rem; }
  .verdict.buy { background: var(--beacon-fill); color: #fff; }
  .doubt { background: var(--buff); color: var(--buff-ink); padding: 14px 20px; border-radius: 12px; display: grid; gap: 4px; }
  .doubt h3 { font-size: 1rem; }
  .actions { display: flex; flex-wrap: wrap; gap: 8px; }
  .section { font-size: 1.05rem; }
  dl { display: grid; }
  dl div { display: flex; justify-content: space-between; gap: 16px; padding: 10px 0; border-top: 1px solid var(--line); }
  dt { color: var(--ink-2); }
  dd { font-weight: 600; }
  form { display: grid; gap: 14px; }
</style>
